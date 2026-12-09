<?php
declare(strict_types=1);

/**
 * Canonical identifier generators per Project Flow Documentation.html:
 * BatchCode = MobCode(2) + DistCode(2) + CourseCode(3) + MMYYYY(6) + "/" + SeqNo(2)
 */
function format_batch_code(
    string $mobcode,
    string $distCode,
    string $courseCode,
    string $mmyyyy,
    int $seq
): string {
    return sprintf(
        '%s%s%s%s/%02d',
        str_pad($mobcode, 2, '0', STR_PAD_LEFT),
        str_pad($distCode, 2, '0', STR_PAD_LEFT),
        str_pad($courseCode, 3, '0', STR_PAD_LEFT),
        $mmyyyy,
        $seq
    );
}

function batch_code_compact(string $batchCode): string
{
    return str_replace('/', '', $batchCode);
}

function format_reg_no(string $batchCode, int $seq): string
{
    return sprintf('%s/%03d', $batchCode, $seq);
}

function format_student_id(string $batchCode, int $seq): string
{
    return sprintf('%s%03d', batch_code_compact($batchCode), $seq);
}

function format_exam_id(string $batchCode, int $seq, int $attemptNo = 1): string
{
    $base = sprintf('EID-%s%03d', batch_code_compact($batchCode), $seq);
    return $attemptNo <= 1 ? $base : sprintf('%s-A%d', $base, $attemptNo);
}

function format_payment_code(string $batchCode, string $actorCode, int $seq): string
{
    return sprintf('%s/%s/%03d', $batchCode, str_pad($actorCode, 2, '0', STR_PAD_LEFT), $seq);
}

/**
 * Annexure III fee constants & thresholds.
 */
function fee_rules_for_duration(int $durationHrs): array
{
    $over300 = $durationHrs > 300;
    return [
        'duration' => $durationHrs,
        'reg_fee' => $over300 ? 200.00 : 100.00,
        'exam_fee' => $over300 ? 1300.00 : 800.00,
        'hq_rate' => 52.50,
        'mob_rate' => 20.00,
    ];
}

function format_inr(float $amount): string
{
    $sign = $amount < 0 ? '-' : '';
    return $sign . '₹' . number_format(abs($amount), 2);
}
