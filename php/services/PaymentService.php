<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../middleware/rbac.php';

use Dompdf\Dompdf;
use Dompdf\Options;

class PaymentService
{
    /**
     * Exact 4-Scenario Fee Calculation Engine (Annexure III).
     */
    public static function calculateRowBreakdown(int $durationHrs, int $attemptNo, string $resultStatus): array
    {
        $rules = fee_rules_for_duration($durationHrs);
        $baseHqCourse = round($durationHrs * $rules['hq_rate'], 2);
        $baseMobCourse = round($durationHrs * $rules['mob_rate'], 2);
        $isPass = ($resultStatus === 'PASS');
        $isFirst = ($attemptNo <= 1);

        // NIELIT HQ 4-scenario logic
        if ($isFirst && $isPass) {
            $hqCourse = $baseHqCourse; // 100%
            $hqReg = $rules['reg_fee'];
            $hqExam = $rules['exam_fee'];
        } elseif ($isFirst && !$isPass) {
            $hqCourse = round($baseHqCourse * 0.30, 2); // 30%
            $hqReg = $rules['reg_fee'];
            $hqExam = 0.00;
        } elseif (!$isFirst && $isPass) {
            $hqCourse = round($baseHqCourse * 0.70, 2); // remaining 70%
            $hqReg = 0.00;
            $hqExam = $rules['exam_fee'];
        } else {
            $hqCourse = 0.00;
            $hqReg = 0.00;
            $hqExam = 0.00;
        }
        $hqNet = round($hqCourse + $hqReg + $hqExam, 2);

        // Mobilizer 4-scenario logic
        if ($isPass) {
            $mobCourse = $baseMobCourse;
            $mobDeduction = 0.00;
        } else {
            $mobCourse = 0.00;
            $mobDeduction = $rules['exam_fee'];
        }
        $mobNet = round($mobCourse - $mobDeduction, 2);

        return [
            'nielit' => [
                'course_fee' => $hqCourse,
                'reg_fee' => $hqReg,
                'exam_fee' => $hqExam,
                'exam_deduction' => 0.00,
                'net_amount' => $hqNet,
            ],
            'mobilizer' => [
                'course_fee' => $mobCourse,
                'reg_fee' => 0.00,
                'exam_fee' => 0.00,
                'exam_deduction' => $mobDeduction,
                'net_amount' => $mobNet,
            ],
        ];
    }

    /**
     * Generates BOTH NIELIT HQ and MOBILIZER vouchers atomically inside a single PDO transaction.
     */
    public static function generateDualVouchers(string $batchCode, string $monthYm, string $adminUser, string $adminCode = '01'): array
    {
        $voucherMonth = $monthYm . '-01';
        $pdo = getDbConnection();
        $pdo->beginTransaction();

        try {
            $batchStmt = $pdo->prepare(
                'SELECT b.*, c.duration, c.course_name
                 FROM batchcode_master b
                 JOIN course_master c ON c.course_code = b.course_code
                 WHERE b.batch_code = :bc FOR UPDATE'
            );
            $batchStmt->execute([':bc' => $batchCode]);
            $batch = $batchStmt->fetch();
            if (!$batch) {
                throw new RuntimeException('Batch not found.');
            }

            $existingStmt = $pdo->prepare(
                'SELECT payment_id, voucher_type, status
                 FROM payments
                 WHERE batch_code = :bc AND voucher_month = :vm FOR UPDATE'
            );
            $existingStmt->execute([':bc' => $batchCode, ':vm' => $voucherMonth]);
            $existing = $existingStmt->fetchAll();
            foreach ($existing as $ex) {
                if ($ex['status'] !== 'DRAFT') {
                    throw new RuntimeException("Vouchers for {$batchCode} ({$monthYm}) are {$ex['status']} and locked.");
                }
            }
            if ($existing !== []) {
                $delStmt = $pdo->prepare('DELETE FROM payments WHERE batch_code = :bc AND voucher_month = :vm AND status = "DRAFT"');
                $delStmt->execute([':bc' => $batchCode, ':vm' => $voucherMonth]);
            }

            $resStmt = $pdo->prepare(
                "SELECT r.result_id, r.reg_no, r.attempt_no, r.result_status
                 FROM result r
                 JOIN students s ON s.reg_no = r.reg_no
                 WHERE s.batch_code = :bc AND s.biometric_status = 'VERIFIED'
                 ORDER BY r.reg_no ASC, r.attempt_no ASC"
            );
            $resStmt->execute([':bc' => $batchCode]);
            $results = $resStmt->fetchAll();
            if ($results === []) {
                throw new RuntimeException("No verified exam results found for batch {$batchCode}.");
            }

            $duration = (int) $batch['duration'];
            $passedCount = 0;
            $failedCount = 0;

            $hqTotals = ['course' => 0.0, 'reg' => 0.0, 'exam' => 0.0, 'net' => 0.0];
            $mobTotals = ['course' => 0.0, 'ded' => 0.0, 'net' => 0.0];
            $hqItems = [];
            $mobItems = [];

            foreach ($results as $r) {
                if ($r['result_status'] === 'PASS') {
                    $passedCount++;
                } else {
                    $failedCount++;
                }

                $bd = self::calculateRowBreakdown($duration, (int) $r['attempt_no'], (string) $r['result_status']);
                $hq = $bd['nielit'];
                $mb = $bd['mobilizer'];

                $hqTotals['course'] += $hq['course_fee'];
                $hqTotals['reg'] += $hq['reg_fee'];
                $hqTotals['exam'] += $hq['exam_fee'];
                $hqTotals['net'] += $hq['net_amount'];

                $mobTotals['course'] += $mb['course_fee'];
                $mobTotals['ded'] += $mb['exam_deduction'];
                $mobTotals['net'] += $mb['net_amount'];

                $hqItems[] = ['result' => $r, 'bd' => $hq];
                $mobItems[] = ['result' => $r, 'bd' => $mb];
            }

            $seqStmt = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE batch_code = :bc AND voucher_type = :vt FOR UPDATE');

            $seqStmt->execute([':bc' => $batchCode, ':vt' => 'NIELIT']);
            $hqSeq = ((int) $seqStmt->fetchColumn()) + 1;
            $hqCode = format_payment_code($batchCode, $adminCode, $hqSeq);

            $seqStmt->execute([':bc' => $batchCode, ':vt' => 'MOBILIZER']);
            $mobSeq = ((int) $seqStmt->fetchColumn()) + 1;
            $mobCode = format_payment_code($batchCode, $batch['mobcode'], $mobSeq);

            $insPay = $pdo->prepare(
                'INSERT INTO payments
                 (payment_code, batch_code, mobcode, voucher_type, voucher_month,
                  passed_count, failed_count, course_fee_total, reg_fee_total, exam_fee_total,
                  reappear_deduction, net_claimable, status, generated_by)
                 VALUES
                 (:payment_code, :batch_code, :mobcode, :voucher_type, :voucher_month,
                  :passed_count, :failed_count, :course_fee_total, :reg_fee_total, :exam_fee_total,
                  :reappear_deduction, :net_claimable, "DRAFT", :generated_by)'
            );

            $insItem = $pdo->prepare(
                'INSERT INTO payment_items
                 (payment_id, result_id, reg_no, attempt_no, result_status, course_fee, reg_fee, exam_fee, exam_deduction, net_amount)
                 VALUES
                 (:payment_id, :result_id, :reg_no, :attempt_no, :result_status, :course_fee, :reg_fee, :exam_fee, :exam_deduction, :net_amount)'
            );

            // NIELIT HQ Voucher
            $insPay->execute([
                ':payment_code' => $hqCode,
                ':batch_code' => $batchCode,
                ':mobcode' => $batch['mobcode'],
                ':voucher_type' => 'NIELIT',
                ':voucher_month' => $voucherMonth,
                ':passed_count' => $passedCount,
                ':failed_count' => $failedCount,
                ':course_fee_total' => round($hqTotals['course'], 2),
                ':reg_fee_total' => round($hqTotals['reg'], 2),
                ':exam_fee_total' => round($hqTotals['exam'], 2),
                ':reappear_deduction' => 0.00,
                ':net_claimable' => round($hqTotals['net'], 2),
                ':generated_by' => $adminUser,
            ]);
            $hqPaymentId = (int) $pdo->lastInsertId();
            foreach ($hqItems as $item) {
                $insItem->execute([
                    ':payment_id' => $hqPaymentId,
                    ':result_id' => $item['result']['result_id'],
                    ':reg_no' => $item['result']['reg_no'],
                    ':attempt_no' => $item['result']['attempt_no'],
                    ':result_status' => $item['result']['result_status'],
                    ':course_fee' => $item['bd']['course_fee'],
                    ':reg_fee' => $item['bd']['reg_fee'],
                    ':exam_fee' => $item['bd']['exam_fee'],
                    ':exam_deduction' => 0.00,
                    ':net_amount' => $item['bd']['net_amount'],
                ]);
            }

            // MOBILIZER Voucher
            $insPay->execute([
                ':payment_code' => $mobCode,
                ':batch_code' => $batchCode,
                ':mobcode' => $batch['mobcode'],
                ':voucher_type' => 'MOBILIZER',
                ':voucher_month' => $voucherMonth,
                ':passed_count' => $passedCount,
                ':failed_count' => $failedCount,
                ':course_fee_total' => round($mobTotals['course'], 2),
                ':reg_fee_total' => 0.00,
                ':exam_fee_total' => 0.00,
                ':reappear_deduction' => round($mobTotals['ded'], 2),
                ':net_claimable' => round($mobTotals['net'], 2),
                ':generated_by' => $adminUser,
            ]);
            $mobPaymentId = (int) $pdo->lastInsertId();
            foreach ($mobItems as $item) {
                $insItem->execute([
                    ':payment_id' => $mobPaymentId,
                    ':result_id' => $item['result']['result_id'],
                    ':reg_no' => $item['result']['reg_no'],
                    ':attempt_no' => $item['result']['attempt_no'],
                    ':result_status' => $item['result']['result_status'],
                    ':course_fee' => $item['bd']['course_fee'],
                    ':reg_fee' => 0.00,
                    ':exam_fee' => 0.00,
                    ':exam_deduction' => $item['bd']['exam_deduction'],
                    ':net_amount' => $item['bd']['net_amount'],
                ]);
            }

            $pdo->commit();
            return ['nielit_payment_id' => $hqPaymentId, 'mobilizer_payment_id' => $mobPaymentId];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function listVouchers(?string $mobcode = null, ?string $voucherType = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = 'SELECT p.*, m.pro_name AS mobilizer_name, m.orgname,
                       c.course_name, c.duration, d.district_name
                FROM payments p
                JOIN batchcode_master b ON b.batch_code = p.batch_code
                JOIN mobilizer m ON m.mobcode = p.mobcode
                JOIN course_master c ON c.course_code = b.course_code
                JOIN district_master d ON d.dist_code = b.dist_code
                WHERE 1=1';

        if (is_mobilizer()) {
            $sql .= " AND p.voucher_type = 'MOBILIZER'";
        } else {
            if ($mobcode !== null && $mobcode !== '') {
                $sql .= ' AND p.mobcode = :mobcode';
                $params[':mobcode'] = $mobcode;
            }
            if ($voucherType !== null && in_array($voucherType, ['NIELIT', 'MOBILIZER'], true)) {
                $sql .= ' AND p.voucher_type = :vt';
                $params[':vt'] = $voucherType;
            }
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'p');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY p.generated_at DESC, p.payment_id DESC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function transitionStatus(int $paymentId, string $newStatus, string $adminUser): void
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare('SELECT status FROM payments WHERE payment_id = :id LIMIT 1');
        $stmt->execute([':id' => $paymentId]);
        $current = $stmt->fetchColumn();
        if (!$current) {
            throw new RuntimeException('Payment voucher not found.');
        }

        $allowed = match ($current) {
            'DRAFT' => ['APPROVED'],
            'APPROVED' => ['SUBMITTED'],
            default => [],
        };
        if (!in_array($newStatus, $allowed, true)) {
            throw new RuntimeException("Invalid status transition from {$current} to {$newStatus}.");
        }

        if ($newStatus === 'APPROVED') {
            $upd = $pdo->prepare(
                'UPDATE payments SET status = "APPROVED", approved_by = :by, approved_at = NOW() WHERE payment_id = :id'
            );
            $upd->execute([':by' => $adminUser, ':id' => $paymentId]);
        } else {
            $upd = $pdo->prepare('UPDATE payments SET status = "SUBMITTED" WHERE payment_id = :id');
            $upd->execute([':id' => $paymentId]);
        }
    }

    public static function getVoucherWithItems(int $paymentId): array
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT p.*, m.pro_name AS mobilizer_name, m.orgname, m.email AS mob_email, m.phone1 AS mob_phone,
                    b.start_date, b.end_date, c.course_code, c.course_name, c.duration,
                    d.district_name
             FROM payments p
             JOIN batchcode_master b ON b.batch_code = p.batch_code
             JOIN mobilizer m ON m.mobcode = p.mobcode
             JOIN course_master c ON c.course_code = b.course_code
             JOIN district_master d ON d.dist_code = b.dist_code
             WHERE p.payment_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $paymentId]);
        $voucher = $stmt->fetch();

        if (!$voucher) {
            http_response_code(404);
            exit('Voucher not found.');
        }

        if (is_mobilizer() && ($voucher['voucher_type'] !== 'MOBILIZER' || $voucher['mobcode'] !== current_mobcode())) {
            http_response_code(403);
            exit('403 Forbidden: Access denied to this payment voucher.');
        }

        $itemsStmt = $pdo->prepare(
            'SELECT pi.*, s.full_name, s.student_id, r.application_number
             FROM payment_items pi
             JOIN students s ON s.reg_no = pi.reg_no
             JOIN result r ON r.result_id = pi.result_id
             WHERE pi.payment_id = :id
             ORDER BY pi.reg_no ASC, pi.attempt_no ASC'
        );
        $itemsStmt->execute([':id' => $paymentId]);
        $voucher['items'] = $itemsStmt->fetchAll();

        return $voucher;
    }

    public static function streamVoucherPdf(int $paymentId): never
    {
        $v = self::getVoucherWithItems($paymentId);
        $isHq = $v['voucher_type'] === 'NIELIT';
        $title = $isHq ? 'NIELIT KOLKATA — HQ CLAIM PAYMENT VOUCHER' : 'NIELIT KOLKATA — MOBILIZER PAYMENT VOUCHER';

        $rowsHtml = '';
        $i = 1;
        foreach ($v['items'] as $it) {
            $rowsHtml .= '<tr>'
                . '<td>' . ($i++) . '</td>'
                . '<td class="mono">' . e($it['reg_no']) . '</td>'
                . '<td>' . e($it['full_name']) . '</td>'
                . '<td style="text-align:center">' . e((string) $it['attempt_no']) . '</td>'
                . '<td>' . e($it['result_status']) . '</td>'
                . '<td class="num">' . number_format((float) $it['course_fee'], 2) . '</td>'
                . ($isHq
                    ? '<td class="num">' . number_format((float) $it['reg_fee'], 2) . '</td>'
                      . '<td class="num">' . number_format((float) $it['exam_fee'], 2) . '</td>'
                    : '<td class="num" style="color:#B52A2A">-' . number_format((float) $it['exam_deduction'], 2) . '</td>')
                . '<td class="num"><strong>' . number_format((float) $it['net_amount'], 2) . '</strong></td>'
                . '</tr>';
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#1A2440}
            .hdr{background:#0F2340;color:#fff;padding:14px 18px;border-bottom:4px solid #0A7EA4}
            .hdr h2{margin:0;font-size:14px}
            .sub{font-size:10px;color:#CBD5E8;margin-top:3px}
            .box{background:#F0F4F9;border-left:4px solid #0A7EA4;padding:9px 12px;margin:10px 0}
            table{width:100%;border-collapse:collapse;margin-top:8px}
            th{background:#0F2340;color:#fff;padding:6px;font-size:9.5px;text-align:left}
            td{padding:5px 6px;border-bottom:1px solid #CBD5E8;font-size:9.5px}
            .num{text-align:right;font-family:DejaVu Sans Mono,monospace}
            .mono{font-family:DejaVu Sans Mono,monospace}
            .summary{margin-top:12px;width:48%;margin-left:auto;border:1px solid #CBD5E8}
            .summary td{padding:5px 8px}
            .total-row{background:#0F2340;color:#fff;font-weight:bold}
        </style></head><body>
        <div class="hdr">
            <h2>' . e($title) . '</h2>
            <div class="sub">West Bengal District Operations · Status: ' . e($v['status'])
            . ($v['status'] !== 'DRAFT' ? ' (LOCKED)' : '') . '</div>
        </div>
        <div class="box">
            <strong>Voucher Code:</strong> <span class="mono">' . e($v['payment_code']) . '</span> &nbsp;|&nbsp;
            <strong>Month:</strong> ' . e(date('F Y', strtotime($v['voucher_month']))) . '<br>
            <strong>Batch:</strong> <span class="mono">' . e($v['batch_code']) . '</span> &nbsp;|&nbsp;
            <strong>Course:</strong> ' . e($v['course_name']) . ' (' . e((string) $v['duration']) . ' hrs)<br>
            <strong>Mobilizer:</strong> ' . e($v['mobilizer_name']) . ' (' . e($v['orgname']) . ') &nbsp;|&nbsp;
            <strong>District:</strong> ' . e($v['district_name']) . '
        </div>
        <table>
            <thead><tr>
                <th>#</th><th>Reg No</th><th>Student Name</th><th>Att.</th><th>Result</th>
                <th style="text-align:right">Course Fee (₹)</th>'
                . ($isHq
                    ? '<th style="text-align:right">Reg Fee (₹)</th><th style="text-align:right">Exam Fee (₹)</th>'
                    : '<th style="text-align:right">Exam Deduction (₹)</th>')
                . '<th style="text-align:right">Net (₹)</th>
            </tr></thead>
            <tbody>' . $rowsHtml . '</tbody>
        </table>
        <table class="summary">
            <tr><td>Passed / Failed+Absent</td><td class="num">' . (int) $v['passed_count'] . ' / ' . (int) $v['failed_count'] . '</td></tr>
            <tr><td>Course Fee Total</td><td class="num">₹' . number_format((float) $v['course_fee_total'], 2) . '</td></tr>'
            . ($isHq
                ? '<tr><td>Reg Fee Total</td><td class="num">₹' . number_format((float) $v['reg_fee_total'], 2) . '</td></tr>
                   <tr><td>Exam Fee Total (HQ)</td><td class="num">₹' . number_format((float) $v['exam_fee_total'], 2) . '</td></tr>'
                : '<tr><td>Reappear / Fail Exam Deduction</td><td class="num" style="color:#B52A2A">-₹' . number_format((float) $v['reappear_deduction'], 2) . '</td></tr>')
            . '<tr class="total-row"><td>Net Claimable</td><td class="num">₹' . number_format((float) $v['net_claimable'], 2) . '</td></tr>
        </table>
        <p style="margin-top:26px;font-size:9.5px;color:#4A5568">
            Generated by: ' . e($v['generated_by']) . ' on ' . e($v['generated_at'])
            . ($v['approved_by'] ? ' · Approved by: ' . e($v['approved_by']) . ' on ' . e($v['approved_at']) : '') . '
        </p>
        </body></html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $safeCode = str_replace('/', '_', $v['payment_code']);
        $dompdf->stream("voucher_{$safeCode}.pdf", ['Attachment' => true]);
        exit;
    }
}
