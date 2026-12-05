<?php
/**
 * Batch number helpers — assign company batch codes by joining date.
 *
 * Examples:
 *   DHOTHAR HR SERVICES S.R.L → D0001
 *   DIG LOGISTICS S.R.L       → L0001
 */

/**
 * Company name → letter code
 */
function batch_number_company_map()
{
    return [
        'DHOTHAR HR SERVICES S.R.L' => 'D',
        'DHOTHAR INTERNATINOAL IMPEX S.R.L' => 'I',
        'DIG LOGISTICS S.R.L' => 'L',
        'PASIO' => 'P',
        'RENT WITH ME S.R.L' => 'R',
    ];
}

/**
 * Add batch_number column if it is missing.
 */
function batch_number_ensure_column($db)
{
    $db->sql("SHOW COLUMNS FROM `add_employee_details` LIKE 'batch_number'");
    $cols = $db->getResult();

    if (!empty($cols) && is_array($cols)) {
        return;
    }

    $db->execute(
        "ALTER TABLE `add_employee_details`
         ADD COLUMN `batch_number` varchar(50) DEFAULT NULL AFTER `company_name`"
    );
}

/**
 * Build batch code like: D0001
 */
function batch_number_format($letter, $num)
{
    return $letter . str_pad((string) $num, 4, '0', STR_PAD_LEFT);
}

/**
 * Rebuild batch numbers for one company (or all mapped companies).
 * Order: earliest date_joining first, then lowest id.
 */
function batch_number_rebuild($db, $company_name = null)
{
    batch_number_ensure_column($db);

    $map = batch_number_company_map();

    // Full rebuild: clear codes for companies that are not mapped
    if ($company_name === null || $company_name === '') {
        $safe_names = [];
        foreach (array_keys($map) as $name) {
            $safe_names[] = "'" . $db->escape($name) . "'";
        }
        if (!empty($safe_names)) {
            $db->execute(
                "UPDATE `add_employee_details`
                 SET `batch_number` = NULL
                 WHERE `company_name` NOT IN (" . implode(',', $safe_names) . ")"
            );
        }
        $companies = $map;
    } else {
        // Single company: skip if not mapped
        if (!isset($map[$company_name])) {
            return;
        }
        $companies = [$company_name => $map[$company_name]];
    }

    foreach ($companies as $company => $letter) {
        $safe = $db->escape($company);

        $db->select(
            'add_employee_details',
            'id',
            null,
            "company_name = '$safe'",
            'date_joining ASC, id ASC'
        );
        $rows = $db->getResult();

        if (empty($rows) || !is_array($rows)) {
            continue;
        }

        $num = 1;
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $code = batch_number_format($letter, $num);
            $safe_code = $db->escape($code);
            $db->update(
                'add_employee_details',
                ['batch_number' => $safe_code],
                "id = $id"
            );
            $num++;
        }
    }
}

/**
 * Clear batch number for one employee (used when company has no mapping).
 */
function batch_number_clear_employee($db, $employee_id)
{
    $id = (int) $employee_id;
    if ($id <= 0) {
        return;
    }
    batch_number_ensure_column($db);
    $db->execute("UPDATE `add_employee_details` SET `batch_number` = NULL WHERE `id` = $id");
}
