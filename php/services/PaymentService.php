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
            "SELECT pi.*, s.nielit_reg_no,
                    TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                    r.application_number
             FROM payment_items pi
             JOIN students s ON s.reg_no = pi.reg_no
             JOIN result r ON r.result_id = pi.result_id
             WHERE pi.payment_id = :id
             ORDER BY pi.reg_no ASC, pi.attempt_no ASC"
        );
        $itemsStmt->execute([':id' => $paymentId]);
        $voucher['items'] = $itemsStmt->fetchAll();

        self::enrichVoucherBreakdown($voucher);

        return $voucher;
    }

    /**
     * Builds formula strings per candidate and grouped Passed vs Failed/Absent summary totals.
     */
    private static function enrichVoucherBreakdown(array &$voucher): void
    {
        $isHq = $voucher['voucher_type'] === 'NIELIT';
        $duration = (int) ($voucher['duration'] ?? 0);
        $rules = fee_rules_for_duration($duration);

        $passed = ['count' => 0, 'course' => 0.0, 'reg' => 0.0, 'exam' => 0.0, 'net' => 0.0];
        $failed = ['count' => 0, 'course' => 0.0, 'reg' => 0.0, 'deduction' => 0.0, 'net' => 0.0];

        foreach ($voucher['items'] as &$it) {
            $isPass = $it['result_status'] === 'PASS';
            $isFirst = ((int) $it['attempt_no']) <= 1;
            $cFee = (float) $it['course_fee'];
            $rFee = (float) $it['reg_fee'];
            $eFee = (float) $it['exam_fee'];
            $ded = (float) $it['exam_deduction'];
            $net = (float) $it['net_amount'];

            if ($isHq) {
                if ($isPass && $isFirst) {
                    $it['formula'] = "{$duration}h × ₹52.50 + ₹" . number_format($eFee, 2) . ' Exam + ₹' . number_format($rFee, 2) . ' Reg';
                } elseif ($isPass) {
                    $it['formula'] = "{$duration}h × ₹52.50 × 70% + ₹" . number_format($eFee, 2) . ' Exam + ₹0.00 Reg';
                } elseif ($isFirst) {
                    $it['formula'] = "{$duration}h × ₹52.50 × 30% + ₹" . number_format($rFee, 2) . ' Reg (No Exam Fee)';
                } else {
                    $it['formula'] = '₹0.00 Course + ₹0.00 Reg (No Exam Fee)';
                }
            } else {
                if ($isPass) {
                    $it['formula'] = "{$duration}h × ₹20.00";
                } else {
                    $it['formula'] = '₹0.00 Claim − ₹' . number_format($ded, 2) . ' Exam Fee';
                }
            }

            if ($isPass) {
                $passed['count']++;
                $passed['course'] += $cFee;
                $passed['reg'] += $rFee;
                $passed['exam'] += $eFee;
                $passed['net'] += $net;
            } else {
                $failed['count']++;
                $failed['course'] += $cFee;
                $failed['reg'] += $rFee;
                $failed['deduction'] += $ded;
                $failed['net'] += $net;
            }
        }
        unset($it);

        $perPassHqCourse = round($duration * $rules['hq_rate'], 2);
        $perPassHqTotal = round($perPassHqCourse + $rules['exam_fee'] + $rules['reg_fee'], 2);
        $perFailHqCourse = round($perPassHqCourse * 0.30, 2);
        $perFailHqTotal = round($perFailHqCourse + $rules['reg_fee'], 2);
        $perPassMobCourse = round($duration * $rules['mob_rate'], 2);

        $voucher['summary'] = [
            'duration' => $duration,
            'rules' => $rules,
            'rates' => [
                'hq_pass_course' => $perPassHqCourse,
                'hq_pass_total' => $perPassHqTotal,
                'hq_fail_course' => $perFailHqCourse,
                'hq_fail_total' => $perFailHqTotal,
                'mob_pass_course' => $perPassMobCourse,
            ],
            'passed' => array_map(static fn($v) => is_int($v) ? $v : round((float) $v, 2), $passed),
            'failed' => array_map(static fn($v) => is_int($v) ? $v : round((float) $v, 2), $failed),
        ];
    }

    public static function streamVoucherPdf(int $paymentId): never
    {
        $v = self::getVoucherWithItems($paymentId);
        $isHq = $v['voucher_type'] === 'NIELIT';
        $sum = $v['summary'];
        $dur = (int) $sum['duration'];
        $rules = $sum['rules'];
        $rates = $sum['rates'];
        $passed = $sum['passed'];
        $failed = $sum['failed'];
        $title = $isHq ? 'NIELIT KOLKATA — HQ CLAIM PAYMENT VOUCHER' : 'NIELIT KOLKATA — MOBILIZER PAYMENT VOUCHER';

        $rowsHtml = '';
        $i = 1;
        foreach ($v['items'] as $it) {
            $rowsHtml .= '<tr>'
                . '<td>' . ($i++) . '</td>'
                . '<td class="mono">' . e($it['reg_no']) . '</td>'
                . '<td class="mono">' . e($it['nielit_reg_no'] ?: '-') . '</td>'
                . '<td>' . e($it['full_name']) . '</td>'
                . '<td class="mono">' . e($it['application_number'] ?: '-') . '</td>'
                . '<td style="text-align:center">#' . e((string) $it['attempt_no']) . '</td>'
                . '<td>' . e($it['result_status']) . '</td>'
                . '<td style="font-size:8px;color:#334155">' . e($it['formula']) . '</td>'
                . '<td class="num">' . number_format((float) $it['course_fee'], 2) . '</td>'
                . ($isHq
                    ? '<td class="num">' . number_format((float) $it['reg_fee'], 2) . '</td>'
                      . '<td class="num">' . number_format((float) $it['exam_fee'], 2) . '</td>'
                    : '<td class="num" style="color:#B52A2A">-' . number_format((float) $it['exam_deduction'], 2) . '</td>')
                . '<td class="num"><strong>' . number_format((float) $it['net_amount'], 2) . '</strong></td>'
                . '</tr>';
        }

        if ($isHq) {
            $leftBox = '
                <div class="sum-title sum-pass">A. Passed Candidates Summary (' . (int) $passed['count'] . ')</div>
                <div class="sum-line">Per Candidate: <strong>' . $dur . 'h × ₹52.50</strong> (₹' . number_format($rates['hq_pass_course'], 2) . ') + Exam (₹' . number_format($rules['exam_fee'], 2) . ') + Regn (₹' . number_format($rules['reg_fee'], 2) . ') = <strong>₹' . number_format($rates['hq_pass_total'], 2) . '</strong></div>
                <div class="sum-line">Course Charges (' . $dur . 'h × ₹52.50): <span class="mono">₹' . number_format($passed['course'], 2) . '</span></div>
                <div class="sum-line">+ Exam Charges: <span class="mono">₹' . number_format($passed['exam'], 2) . '</span></div>
                <div class="sum-line">+ Registration Charges: <span class="mono">₹' . number_format($passed['reg'], 2) . '</span></div>
                <div class="sum-line">Number of Candidates Passed: <strong>' . (int) $passed['count'] . '</strong></div>
                <div class="sum-sub sum-pass">Passed Subtotal Payable: <span class="mono">₹' . number_format($passed['net'], 2) . '</span></div>';

            $rightBox = '
                <div class="sum-title sum-fail">B. Failed / Absent Candidates Summary (' . (int) $failed['count'] . ')</div>
                <div class="sum-line">Per Candidate: <strong>' . $dur . 'h × ₹52.50 × 30%</strong> (₹' . number_format($rates['hq_fail_course'], 2) . ') + Regn (₹' . number_format($rules['reg_fee'], 2) . ') + Exam (₹0.00) = <strong>₹' . number_format($rates['hq_fail_total'], 2) . '</strong></div>
                <div class="sum-line">Course Charges (' . $dur . 'h × ₹52.50 × 30%): <span class="mono">₹' . number_format($failed['course'], 2) . '</span></div>
                <div class="sum-line">+ Registration Charges: <span class="mono">₹' . number_format($failed['reg'], 2) . '</span></div>
                <div class="sum-line">+ Exam Fees: <span class="mono">₹0.00 (No Exam Fees)</span></div>
                <div class="sum-line">Number of Candidates Failed / Absent: <strong>' . (int) $failed['count'] . '</strong></div>
                <div class="sum-sub">Failed / Absent Subtotal Payable: <span class="mono">₹' . number_format($failed['net'], 2) . '</span></div>';
        } else {
            $leftBox = '
                <div class="sum-title sum-pass">A. Passed Candidates Summary (' . (int) $passed['count'] . ')</div>
                <div class="sum-line">Per Candidate: <strong>' . $dur . 'h × ₹20.00</strong> = <strong>₹' . number_format($rates['mob_pass_course'], 2) . '</strong></div>
                <div class="sum-line">Number of Candidates Passed: <strong>' . (int) $passed['count'] . '</strong></div>
                <div class="sum-sub sum-pass">Total Passed Course Claim: <span class="mono">₹' . number_format($passed['course'], 2) . '</span></div>';

            $rightBox = '
                <div class="sum-title sum-fail">B. Failed / Absent Deductions (' . (int) $failed['count'] . ')</div>
                <div class="sum-line">Course Claim: <span class="mono">₹0.00 (No Claim)</span></div>
                <div class="sum-line">Exam Fee Deduction: <strong>' . (int) $failed['count'] . ' × ₹' . number_format($rules['exam_fee'], 2) . '</strong></div>
                <div class="sum-sub sum-fail">Total Exam Fees Deduction: <span class="mono">-₹' . number_format($failed['deduction'], 2) . '</span></div>';
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1A2440}
            .hdr{background:#0F2340;color:#fff;padding:12px 16px;border-bottom:4px solid #0A7EA4}
            .hdr h2{margin:0;font-size:13.5px}
            .sub{font-size:9.5px;color:#CBD5E8;margin-top:3px}
            .box{background:#F0F4F9;border-left:4px solid #0A7EA4;padding:8px 12px;margin:10px 0;font-size:9.5px}
            table.items{width:100%;border-collapse:collapse;margin-top:8px}
            table.items th{background:#0F2340;color:#fff;padding:5px;font-size:8.5px;text-align:left}
            table.items td{padding:4.5px 5px;border-bottom:1px solid #CBD5E8;font-size:8.5px}
            .num{text-align:right;font-family:DejaVu Sans Mono,monospace}
            .mono{font-family:DejaVu Sans Mono,monospace}
            table.sum-grid{width:100%;border-collapse:separate;border-spacing:8px 0;margin:12px -8px 0}
            td.sum-card{width:50%;vertical-align:top;border:1px solid #CBD5E8;background:#FFFFFF;padding:8px 10px;border-radius:4px}
            .sum-title{font-weight:bold;font-size:9.5px;margin-bottom:5px}
            .sum-pass{color:#1A7A4A}
            .sum-fail{color:#B52A2A}
            .sum-line{font-size:8.5px;color:#334155;margin-bottom:3px;line-height:1.35}
            .sum-sub{font-weight:bold;font-size:9.5px;border-top:1px solid #CBD5E8;padding-top:5px;margin-top:5px}
            .grand-total{margin-top:10px;background:#0F2340;color:#fff;padding:8px 12px;font-weight:bold;font-size:11px;border-radius:4px}
            .grand-total table{width:100%;border-collapse:collapse}
            .grand-total td{color:#fff;font-size:11px;border:none;padding:0}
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
        <table class="items">
            <thead><tr>
                <th>#</th><th>Reg No</th><th>NIELIT Regn No</th><th>Candidate</th><th>NIELIT Exam App ID</th><th>Att.</th><th>Result</th><th>Formula Breakdown</th>
                <th style="text-align:right">Course Fee (₹)</th>'
                . ($isHq
                    ? '<th style="text-align:right">Reg Fee (₹)</th><th style="text-align:right">Exam Fee (₹)</th>'
                    : '<th style="text-align:right">Exam Deduction (₹)</th>')
                . '<th style="text-align:right">Net (₹)</th>
            </tr></thead>
            <tbody>' . $rowsHtml . '</tbody>
        </table>
        <table class="sum-grid">
            <tr>
                <td class="sum-card">' . $leftBox . '</td>
                <td class="sum-card">' . $rightBox . '</td>
            </tr>
        </table>
        <div class="grand-total">
            <table><tr>
                <td>Total Payable / Net Claimable Amount</td>
                <td class="num">₹' . number_format((float) $v['net_claimable'], 2) . '</td>
            </tr></table>
        </div>
        <p style="margin-top:20px;font-size:9px;color:#4A5568">
            Generated by: ' . e($v['generated_by']) . ' on ' . e($v['generated_at'])
            . ($v['approved_by'] ? ' · Approved by: ' . e($v['approved_by']) . ' on ' . e($v['approved_at']) : '') . '
        </p>
        </body></html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->stream(self::formatVoucherFilename($v), ['Attachment' => true]);
        exit;
    }

    public static function formatVoucherFilename(array $voucher): string
    {
        $prefix = ($voucher['voucher_type'] ?? '') === 'NIELIT' ? 'nielit' : 'mobilizer';
        $batch = preg_replace('/[^A-Za-z0-9_-]/', '', batch_code_compact((string) ($voucher['batch_code'] ?? '')));
        $monthYear = date('M_Y');
        return "{$prefix}_{$batch}_{$monthYear}.pdf";
    }
}
