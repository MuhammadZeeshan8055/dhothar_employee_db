<?php
/**
 * Delivery Earnings
 *
 * - Save/update by employee + year + week (no separate edit page)
 * - Auto date range from ISO week
 * - Negative balance from earlier week carries into the next week
 */

include('session.php');
include('database.php');
include('includes/delivery_earnings_helper.php');
include('includes/digital_sign_helper.php');

$obj = new Database();

$current_year = (int) date('o');   // ISO year
$current_week = (int) date('W');   // ISO week
$form_employee_id = (int) ($_GET['employee_id'] ?? 0);
$form_year = (int) ($_GET['week_year'] ?? $current_year);
$form_week = (int) ($_GET['week_number'] ?? $current_week);

if ($form_year < 2000 || $form_year > 2100) {
    $form_year = $current_year;
}

$form_max_week = iso_weeks_in_year($form_year);
if ($form_week < 1 || $form_week > $form_max_week) {
    $form_week = $current_week;
}

list($current_start, $current_end) = iso_week_range($form_year, $form_week);

// ---------------------------------------------------------------------------
// SAVE / UPDATE
// ---------------------------------------------------------------------------
if (isset($_POST['save_delivery_earning'])) {

    $employee_id = (int) ($_POST['employee_id'] ?? 0);
    $week_year = (int) ($_POST['week_year'] ?? $current_year);
    $week_number = (int) ($_POST['week_number'] ?? $current_week);
    $earning = (float) ($_POST['earning'] ?? 0);
    $cash_in_hand = (float) ($_POST['cash_in_hand'] ?? 0);
    $app_tax = (float) ($_POST['app_tax'] ?? 0);
    $others = (float) ($_POST['others'] ?? 0);

    if ($employee_id <= 0) {
        earning_toast('error', 'Please select an employee.');
    }

    $max_week = iso_weeks_in_year($week_year);
    if ($week_year < 2000 || $week_year > 2100 || $week_number < 1 || $week_number > $max_week) {
        earning_toast('error', 'Please select a valid year and week.');
    }

    list($week_start, $week_end) = iso_week_range($week_year, $week_number);

    // Rates for this week (exact, carried, or legacy fallback)
    $rateResult = get_rate_settings_for_week($obj, $employee_id, $week_year, $week_number);
    if (!$rateResult) {
        earning_toast('error', 'No rate settings found for this employee. Set rates first.');
    }
    $rates = $rateResult['data'];

    // Previous week unpaid balance (if any) rolls forward until paid/locked
    $carry = get_prev_carry($obj, $employee_id, $week_year, $week_number);
    $calc = calculate_week_earning($earning, $cash_in_hand, $app_tax, $others, $rates, $carry['prev_carry']);

    // Same employee + year + week → update; otherwise insert
    $existing = find_week_earning($obj, $employee_id, $week_year, $week_number);
    $isUpdate = !empty($existing);

    // If a later (or this) week is Paid → Admin cannot change this week
    if (is_week_paid_locked($obj, 'delivery_earnings', $employee_id, $week_year, $week_number)) {
        earning_toast('error', 'This week is locked because a later week is paid. Only Super Admin can change it.');
    }

    $data = [
        'employee_id' => $employee_id,
        'earning_date' => $week_start,
        'week_year' => $week_year,
        'week_number' => $week_number,
        'week_start' => $week_start,
        'week_end' => $week_end,
        'earning' => money_db($earning),
        'commission' => money_db($calc['commission']),
        'cash_in_hand' => money_db($cash_in_hand),
        'app_tax' => money_db($app_tax),
        'total_earning' => money_db($calc['total_earning']),
        'tax' => money_db($calc['tax']),
        'sc' => money_db($calc['sc']),
        'others' => money_db($others),
        'week_balance' => money_db($calc['week_balance']),
        'prev_carry' => money_db($calc['prev_carry']),
        'adjustment_note' => $carry['note'],
        'total_balance' => money_db($calc['total_balance']),
    ];

    if (!$isUpdate) {
        $data['status'] = 0;
    }

    if ($isUpdate) {
        $save = $obj->update('delivery_earnings', $data, 'id = ' . (int) $existing['id']);
    } else {
        $save = $obj->insert('delivery_earnings', $data);
    }

    if (!$save) {
        earning_toast('error', 'Failed to save delivery earning. Please try again.');
    }

    $cascaded = cascade_following_weeks($obj, $employee_id, $week_year, $week_number);

    $msg = $isUpdate
        ? "Week {$week_number} updated successfully!"
        : 'Delivery earning saved successfully!';

    if ($calc['prev_carry'] != 0.0) {
        $msg .= ' Previous unpaid ' . number_format($calc['prev_carry'], 2) . ' carried forward.';
    }
    if ($cascaded > 0) {
        $msg .= " Updated {$cascaded} later week(s) carry.";
    }

    earning_toast('success', $msg);
}

// ---------------------------------------------------------------------------
// PAGE DATA
// ---------------------------------------------------------------------------
// Only food-delivery employees who already have rate settings
$obj->select(
    'add_employee_details',
    'add_employee_details.*',
    null,
    "add_employee_details.work_type = 'food_delivery' AND add_employee_details.id IN (SELECT DISTINCT employee_id FROM employee_rate_settings)",
    'add_employee_details.name ASC'
);
$employees = $obj->getResult();

$filter_year = (isset($_GET['filter_year']) && $_GET['filter_year'] !== '') ? (int) $_GET['filter_year'] : null;
$filter_week = (isset($_GET['filter_week']) && $_GET['filter_week'] !== '') ? (int) $_GET['filter_week'] : null;
$filter_vehicle_company = trim($_GET['filter_vehicle_company'] ?? '');

$where = [];
if ($filter_year !== null) {
    $where[] = 'delivery_earnings.week_year = ' . $filter_year;
}
if ($filter_week !== null) {
    $where[] = 'delivery_earnings.week_number = ' . $filter_week;
}
$earningsWhere = $where ? implode(' AND ', $where) : null;

$obj->select(
    'delivery_earnings',
    'delivery_earnings.*, add_employee_details.name, add_employee_details.company_name, add_employee_details.type_of_contract, add_employee_details.status AS employee_status',
    'LEFT JOIN add_employee_details ON add_employee_details.id = delivery_earnings.employee_id',
    $earningsWhere,
    'delivery_earnings.week_year ASC, delivery_earnings.week_number ASC, delivery_earnings.id ASC'
);
$earnings = enrich_earnings_with_vehicle($obj, $obj->getResult() ?: []);
if ($filter_vehicle_company !== '') {
    $earnings = array_values(array_filter($earnings, function ($row) use ($filter_vehicle_company) {
        return ($row['vehicle_company_key'] ?? '') === $filter_vehicle_company;
    }));
}

$vehicleCompanies = vehicle_company_filter_options($obj);

// Use the selected table filter for the progress cards. Without a filter,
// show progress for the week currently selected in the earnings form.
$progress_year = $filter_year ?: $form_year;
$progress_week = $filter_week ?: $form_week;

// An employee is eligible when they have settings for this week or any earlier
// week. get_rate_settings_for_week() also supports old settings without a week.
$weekRateSettings = [];
$on_leave_ids = leave_employee_ids_for_week($obj, $progress_year, $progress_week);

foreach ($employees as $employee) {
    $employeeId = (int) ($employee['id'] ?? 0);

    // Skip Leave / Inactive / leave dates in this week
    if (leave_should_skip_earnings($obj, $employee, $progress_year, $progress_week, $on_leave_ids)) {
        continue;
    }

    $rateResult = get_rate_settings_for_week($obj, $employeeId, $progress_year, $progress_week);

    if (!$rateResult) {
        continue;
    }

    $settingRow = $rateResult['data'];
    $settingRow['employee_id'] = $employeeId;
    $settingRow['name'] = $employee['name'] ?? '';
    $settingRow['company_name'] = $employee['company_name'] ?? '';
    $settingRow['rate_source'] = $rateResult['source'];
    $settingRow['source_year'] = $rateResult['source_year'];
    $settingRow['source_week'] = $rateResult['source_week'];
    $weekRateSettings[] = $settingRow;
}

$obj->select(
    'delivery_earnings',
    'employee_id',
    null,
    "week_year = {$progress_year} AND week_number = {$progress_week}"
);
$weekEarningRows = $obj->getResult() ?: [];

$weekEarningEmployeeIds = [];
foreach ($weekEarningRows as $earningRow) {
    $weekEarningEmployeeIds[(int) ($earningRow['employee_id'] ?? 0)] = true;
}

$missingEarnings = [];
foreach ($weekRateSettings as $settingRow) {
    $employeeId = (int) ($settingRow['employee_id'] ?? 0);
    if ($employeeId > 0 && empty($weekEarningEmployeeIds[$employeeId])) {
        $missingEarnings[] = $settingRow;
    }
}

$totalRateSettings = count($weekRateSettings);
$totalRemainingEarnings = count($missingEarnings);

// Latest paid week per employee → locks that week and all earlier weeks
$latestPaidMap = build_latest_paid_map($obj, 'delivery_earnings');

$form_range_label = week_range_label($current_start, $current_end);
?>
<!DOCTYPE html>
<html lang="en">
<meta http-equiv="content-type" content="text/html;charset=UTF-8" />

<head>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Dhothar International" />
    <meta name="author" content="Laborator.co" />
    <link rel="icon" href="<?= $base_url ?>assets/images/favicon.ico">
    <title>Dhothar International Employee DB | Delivery Earnings</title>

    <link rel="stylesheet" href="<?= $base_url ?>assets/css/font-icons/entypo/css/entypo.css">
    <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Noto+Sans:400,700,400italic">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/bootstrap.css">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/neon-core.css">
    <?php include('components/head_theme.php'); ?>
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/select2/select2.css">
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/select2/select2-bootstrap.css">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/delivery_earnings.css">
    <style>
        /* Select2 arrow sprite needs app base URL */
        #earningForm .select2-container .select2-choice .select2-arrow b,
        #s2id_employee_id .select2-choice .select2-arrow b {
            background-image: url('<?= $base_url ?>assets/js/select2/select2.png') !important;
        }

        .bulk-status-actions {
            margin-bottom: 15px;
        }

        .bulk-status-actions .btn {
            margin-right: 8px;
        }

        #selectedCount {
            margin-left: 8px;
            font-size: 13px;
            color: #888;
        }

        .earning-row-paid td {
            background-color: #f4f4f4 !important;
            color: #777;
        }

        .earning-row-paid .earning-checkbox {
            cursor: not-allowed;
        }

        .earning-locked-label {
            font-size: 11px;
        }

        .earning-sign-cell .sign-thumb {
            max-width: 120px;
            max-height: 48px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background: #fff;
            object-fit: contain;
        }

        .rent-by-company-wrap {
            margin-bottom: 20px;
        }

        .rent-by-company-wrap h4 {
            margin: 0 0 10px;
            font-size: 16px;
        }

        #rent-by-company {
            max-width: 520px;
            margin-bottom: 0;
        }

        #rent-by-company tbody tr.rent-company-row:hover {
            background: #f5f9ff;
        }

        #rent-by-company tbody tr.active-company {
            background: #eef6ff;
            font-weight: 600;
        }

        #rent-by-company a {
            color: inherit;
            text-decoration: none;
            display: block;
        }

        .rent-filter-hint {
            font-size: 12px;
            color: #888;
            margin-top: 6px;
        }
    </style>
</head>

<body class="page-body">
    <div class="page-container">
        <div class="sidebar-menu">
            <?php include('components/sidebar.php'); ?>
        </div>
        <div class="main-content">

            <?php include('components/header.php'); ?>
            <hr />

            <?php
            // Open the form automatically when coming from "Add Earnings" / edit link
            $open_earning_form = ($form_employee_id > 0);
            ?>
            <!-- ENTRY FORM (hidden by default — click title to open) -->
            <div class="row">
                <div class="col-md-12">
                    <div class="panel panel-primary earning-entry-panel" id="earningEntryPanel" data-collapsed="<?= $open_earning_form ? '0' : '1' ?>">
                        <div class="panel-heading earning-entry-toggle" id="earningEntryToggle" role="button" tabindex="0" aria-expanded="<?= $open_earning_form ? 'true' : 'false' ?>">
                            <div class="panel-title">
                                Delivery Earning Entry
                                <small class="earning-entry-hint"><?= $open_earning_form ? 'Click to hide' : 'Click to open form' ?></small>
                            </div>
                            <div class="panel-options">
                                <a href="#" data-rel="collapse" rel="collapse" title="Open / close form">
                                    <i class="entypo-down-open"></i>
                                </a>
                            </div>
                        </div>
                        <div class="panel-body earning-entry-body" id="earningEntryBody"<?= $open_earning_form ? '' : ' style="display:none;"' ?>>
                            <form action="delivery_earnings" method="post" id="earningForm">
                                <div class="row">
                                    <div class="col-md-1"></div>
                                    <div class="col-md-10">

                                        <div class="row">
                                            <div class="col-md-5">
                                                <label class="control-label">Name - Company name - Type of Contract</label>
                                                <select name="employee_id" id="employee_id" class="form-control select2"
                                                    data-allow-clear="true" data-placeholder="Search employee..." required>
                                                    <option value=""></option>
                                                    <?php foreach ($employees as $emp): ?>
                                                        <?php
                                                        // Only Active employees in the entry dropdown
                                                        if (!employee_is_active($emp['status'] ?? 1)) {
                                                            continue;
                                                        }
                                                        ?>
                                                        <option value="<?= (int) $emp['id']; ?>"
                                                            <?= (int) $emp['id'] === $form_employee_id ? 'selected' : ''; ?>>
                                                            <?= htmlspecialchars(($emp['name'] ?? '') . ' - ' . ($emp['company_name'] ?? '') . ' - ' . ($emp['type_of_contract'] ?? '')); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <div class="rate-info" id="rateInfo">Select employee to load rate settings.</div>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="control-label">Year</label>
                                                <select name="week_year" id="week_year" class="form-control" required>
                                                    <?= year_options_html($form_year, $current_year); ?>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="control-label">Week</label>
                                                <select name="week_number" id="week_number" class="form-control" required>
                                                    <?= week_options_html($form_week, $form_year); ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="control-label">Date Range</label>
                                                <input type="text" id="week_date_range" class="form-control calc-readonly"
                                                    value="<?= htmlspecialchars($form_range_label); ?>" readonly>
                                                <input type="hidden" name="week_start" id="week_start" value="<?= htmlspecialchars($current_start); ?>">
                                                <input type="hidden" name="week_end" id="week_end" value="<?= htmlspecialchars($current_end); ?>">
                                                <input type="hidden" name="earning_date" id="earning_date" value="<?= htmlspecialchars($current_start); ?>">
                                                <input type="hidden" name="earning_id" id="earning_id" value="">
                                            </div>
                                        </div>

                                        <div class="carry-alert" id="carryAlert"></div>
                                        <hr>

                                        <div class="row">
                                            <div class="col-md-3">
                                                <label class="control-label">Earning</label>
                                                <input type="number" step="0.01" min="0" name="earning" id="earning"
                                                    class="form-control calc-input" value="0">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="control-label">Commission <small class="text-muted">(auto)</small></label>
                                                <input type="text" name="commission" id="commission" class="form-control calc-readonly" readonly value="0.00">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="control-label">Cash in Hand</label>
                                                <input type="number" step="0.01" min="0" name="cash_in_hand" id="cash_in_hand"
                                                    class="form-control calc-input" value="0">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="control-label">App Tax</label>
                                                <input type="number" step="0.01" min="0" name="app_tax" id="app_tax"
                                                    class="form-control calc-input" value="0">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="control-label">Total Earning <small class="text-muted">(auto)</small></label>
                                                <input type="text" name="total_earning" id="total_earning"
                                                    class="form-control calc-readonly total-highlight" readonly value="0.00">
                                            </div>
                                        </div>

                                        <hr>

                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="row">
                                                    <div class="col-md-2">
                                                        <label class="control-label">Tax <small class="text-muted">(auto)</small></label>
                                                        <input type="text" name="tax" id="tax" class="form-control calc-readonly" readonly value="0.00">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="control-label">Vehicle Type <small class="text-muted">(auto)</small></label>
                                                        <input type="text" name="vehicle_type" id="vehicle_type" class="form-control calc-readonly" readonly value="">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label class="control-label">Vehichle Rate <small class="text-muted">(auto)</small></label>
                                                        <input type="text" name="sc" id="sc" class="form-control calc-readonly" readonly value="0.00">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="control-label">Vehicle Company Name <small class="text-muted">(auto)</small></label>
                                                        <input type="text" name="vehicle_company_name" id="vehicle_company_name" class="form-control calc-readonly" readonly value="">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <hr>

                                        <div class="row">
                                            <div class="col-md-3">
                                                <label class="control-label">Others</label>
                                                <input type="number" step="0.01" name="others" id="others"
                                                    class="form-control calc-input" value="0">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="control-label">Week Balance <small class="text-muted">(auto)</small></label>
                                                <input type="text" name="week_balance" id="week_balance" class="form-control calc-readonly" readonly value="0.00">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="control-label">Prev Adjust <small class="text-muted">(auto)</small></label>
                                                <input type="text" id="prev_carry_display" class="form-control calc-readonly" readonly value="0.00">
                                                <input type="hidden" name="prev_carry" id="prev_carry" value="0">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="control-label">Total Balance <small class="text-muted">(auto)</small></label>
                                                <input type="text" name="total_balance" id="total_balance"
                                                    class="form-control calc-readonly total-highlight" readonly value="0.00">
                                            </div>
                                        </div>

                                        <hr>
                                        <div class="text-center">
                                            <button type="submit" name="save_delivery_earning" id="submitEarningBtn" class="btn btn-success">
                                                Submit Details
                                            </button>
                                        </div>

                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <hr />

            <!-- FILTER -->
            <div class="row" style="margin-bottom: 15px;">
                <div class="col-md-12">
                    <form method="get" action="delivery_earnings" class="form-inline">
                        <label class="control-label" style="margin-right: 8px;">Filter</label>
                        <select name="filter_year" class="form-control" style="margin-right: 8px; min-width: 110px;">
                            <option value="">All Years</option>
                            <?= year_options_html($filter_year, $current_year); ?>
                        </select>
                        <select name="filter_week" class="form-control" style="margin-right: 8px; min-width: 130px;">
                            <?= week_options_html($filter_week, $filter_year ?: $current_year, true); ?>
                        </select>
                        <select name="filter_vehicle_company" class="form-control" style="margin-right: 8px; min-width: 180px;">
                            <option value="">All Vehicle Companies</option>
                            <?php foreach ($vehicleCompanies as $vc): ?>
                                <?php $key = $vc['vehicle_company_name'] ?? ''; ?>
                                <option value="<?= htmlspecialchars($key); ?>"
                                    <?= $filter_vehicle_company === $key ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars(vehicle_company_label($key)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm" style="margin-right: 6px;">Apply</button>
                        <a href="delivery_earnings" class="btn btn-default btn-sm">Clear</a>
                    </form>
                </div>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="row" style="display:flex;justify-content:center;flex-wrap:wrap;">
                        <div class="col-md-4 col-sm-6">
                            <div class="tile-stats tile-green">
                                <div class="icon"><i class="entypo-chart-bar"></i></div>
                                <div class="num" data-start="0" data-end="<?= $totalRateSettings; ?>" data-postfix=""
                                    data-duration="1500" data-delay="600"><?= $totalRateSettings; ?></div>
                                <h3>Employees With Rate Settings — Week <?= (int) $progress_week; ?> / <?= (int) $progress_year; ?></h3>
                            </div>
                        </div>
                        <div class="col-md-4 col-sm-6">
                            <a href="#missingEarningsModal" data-toggle="modal" style="display:block;color:inherit;">
                                <div class="tile-stats tile-red" style="cursor:pointer;">
                                    <div class="icon"><i class="entypo-users"></i></div>
                                    <div class="num" data-start="0" data-end="<?= $totalRemainingEarnings; ?>" data-postfix=""
                                        data-duration="1500" data-delay="0"><?= $totalRemainingEarnings; ?></div>
                                    <h3>Remaining Earnings — Week <?= (int) $progress_week; ?> / <?= (int) $progress_year; ?></h3>
                                    <p style="margin:8px 0 0;color:#fff;">Click to view employees</p>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="missingEarningsModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                            <h4 class="modal-title">
                                Missing Earnings — Week <?= (int) $progress_week; ?> / <?= (int) $progress_year; ?>
                            </h4>
                        </div>
                        <div class="modal-body">
                            <?php if (empty($missingEarnings)): ?>
                                <div class="alert alert-success" style="margin-bottom:0;">
                                    Earnings have been entered for all employees with rate settings for this week.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-striped" style="margin-bottom:0;">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Employee</th>
                                                <th>Company</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($missingEarnings as $index => $employee): ?>
                                                <tr>
                                                    <td><?= $index + 1; ?></td>
                                                    <td><?= htmlspecialchars($employee['name'] ?? ''); ?></td>
                                                    <td><?= htmlspecialchars($employee['company_name'] ?? ''); ?></td>
                                                    <td>
                                                        <a class="btn btn-success btn-xs"
                                                            href="delivery_earnings?<?= htmlspecialchars(http_build_query([
                                                                'employee_id' => (int) ($employee['employee_id'] ?? 0),
                                                                'week_year' => (int) $progress_year,
                                                                'week_number' => (int) $progress_week,
                                                            ])); ?>">
                                                            Add Earnings
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <h3>Delivery Earnings<?= $filter_vehicle_company !== '' ? ' — ' . htmlspecialchars(vehicle_company_label($filter_vehicle_company)) : ''; ?></h3>
            <br />

            <div class="bulk-status-actions">
                <button type="button" class="btn btn-success btn-sm" id="markPaidBtn" disabled>
                    Mark Selected as Paid
                </button>
                <?php if (isSuperAdmin()): ?>
                <button type="button" class="btn btn-warning btn-sm" id="markUnpaidBtn" disabled>
                    Mark Selected as Unpaid
                </button>
                <?php endif; ?>
                <span id="selectedCount">0 selected</span>
            </div>

            <table class="table table-bordered datatable table-3" id="table-4">
                <thead>
                    <tr>
                        <th style="width:40px;">
                            <input type="checkbox" id="selectAllEarnings" title="Select all">
                        </th>
                        <th>S.no</th>
                        <th>Employee</th>
                        <th>Company</th>
                        <th>Service Provider</th>
                        <th>Vehicle Type</th>
                        <th>Vehicle Company Name</th>
                        <th>Year</th>
                        <th>Week</th>
                        <th>Date Range</th>
                        <th>Earning</th>
                        <th>Commission</th>
                        <th>Cash in Hand</th>
                        <th>App Tax</th>
                        <th>Total Earning</th>
                        <th>Tax</th>
                        <th>SC Rent</th>
                        <th>Others</th>
                        <th>Week Balance</th>
                        <th>Prev Adjust</th>
                        <th>Total Balance</th>
                        <th>Note</th>
                        <th>Status (Paid/Unpaid)</th>
                        <th>Signature</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (!empty($earnings) && !empty($earnings[0]['id'])) {
                        $sno = 1;
                        foreach ($earnings as $row) {
                            $rangeLabel = week_range_label(
                                $row['week_start'] ?? $row['earning_date'] ?? '',
                                $row['week_end'] ?? ''
                            );
                            $weekBal = row_week_balance($row);
                            $prevCarry = (float) ($row['prev_carry'] ?? 0);
                            $totalBal = (float) $row['total_balance'];
                            $isPaid = (int) ($row['status'] ?? 0) === 1;
                            // Locked if this week OR a later week is paid (Super Admin not locked)
                            $rowLocked = is_week_paid_locked(
                                $obj,
                                'delivery_earnings',
                                (int) ($row['employee_id'] ?? 0),
                                (int) ($row['week_year'] ?? 0),
                                (int) ($row['week_number'] ?? 0),
                                $latestPaidMap
                            );
                            ?>
                            <tr class="<?= ($isPaid || $rowLocked) ? 'earning-row-paid' : '' ?>">
                                <td>
                                    <input type="checkbox" class="earning-checkbox" value="<?= (int) $row['id']; ?>"
                                        <?= $rowLocked ? 'disabled' : '' ?>>
                                </td>
                                <td data-order="<?= $sno; ?>"><?= $sno++; ?></td>
                                <td>
                                    <?= htmlspecialchars($row['name'] ?? ''); ?>
                                    <?= employee_status_badge_html($row['employee_status'] ?? 1); ?>
                                </td>
                                <td><?= htmlspecialchars($row['company_name'] ?? ''); ?></td>
                                <td><?= htmlspecialchars($row['service_providers'] ?? ''); ?></td>
                                <td><?= htmlspecialchars($row['vehicle_type'] ?? ''); ?></td>
                                <td><?= htmlspecialchars($row['vehicle_company_name'] ?? ''); ?></td>
                                <td data-order="<?= (int) ($row['week_year'] ?? 0); ?>"><?= htmlspecialchars($row['week_year'] ?? ''); ?></td>
                                <td data-order="<?= (int) ($row['week_number'] ?? 0); ?>"><?= !empty($row['week_number']) ? 'Week ' . (int) $row['week_number'] : ''; ?></td>
                                <td><?= htmlspecialchars($rangeLabel); ?></td>
                                <td data-order="<?= (float) $row['earning']; ?>"><?= num_display($row['earning']); ?></td>
                                <td data-order="<?= (float) $row['commission']; ?>"><?= num_display($row['commission']); ?></td>
                                <td data-order="<?= (float) $row['cash_in_hand']; ?>"><?= num_display($row['cash_in_hand']); ?></td>
                                <td data-order="<?= (float) $row['app_tax']; ?>"><?= num_display($row['app_tax']); ?></td>
                                <td data-order="<?= (float) $row['total_earning']; ?>"><?= num_display($row['total_earning']); ?></td>
                                <td data-order="<?= (float) $row['tax']; ?>"><?= num_display($row['tax']); ?></td>
                                <td data-order="<?= (float) $row['sc']; ?>"><?= num_display($row['sc']); ?></td>
                                <td data-order="<?= (float) $row['others']; ?>"><?= num_display($row['others']); ?></td>
                                <td data-order="<?= $weekBal; ?>"><?= num_display($weekBal); ?></td>
                                <td data-order="<?= $prevCarry; ?>"><?= num_display($prevCarry); ?></td>
                                <td data-order="<?= $totalBal; ?>">
                                    <strong<?= $totalBal < 0 ? ' style="color:#c62828;"' : ''; ?>>
                                        <?= num_display($totalBal); ?>
                                    </strong>
                                </td>
                                <td><?= htmlspecialchars($row['adjustment_note'] ?? ''); ?></td>
                                <td class="earning-status-cell">
                                    <strong><?= $isPaid ? '<span class="text-success">Paid</span>' : '<span class="text-danger">Unpaid</span>'; ?></strong>
                                </td>
                                <td class="earning-sign-cell">
                                    <?= digital_sign_cell_html($base_url, 'delivery', $row['id'], $row['signature_image'] ?? ''); ?>
                                </td>
                                <td>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                                        <?php if ($rowLocked): ?>
                                            <span class="label label-success earning-locked-label">
                                                <i class="entypo-lock"></i> Locked<?= $isPaid ? '' : ' (later week paid)' ?>
                                            </span>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-primary btn-sm edit-earning-btn"
                                                data-employee-id="<?= (int) ($row['employee_id'] ?? 0); ?>"
                                                data-week-year="<?= (int) ($row['week_year'] ?? 0); ?>"
                                                data-week-number="<?= (int) ($row['week_number'] ?? 0); ?>">
                                                <span class="entypo-pencil"></span> Edit
                                            </button>
                                            <button type="button" class="btn btn-danger btn-sm delete-earning-btn"
                                                data-id="<?= (int) $row['id']; ?>">
                                                <span class="entypo-trash"></span> Delete
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php
                        }
                    }
                    ?>
                </tbody>
            </table>
            <br />

            <?php include('components/footer.php'); ?>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

    <?php if (isset($_SESSION['toast'])): ?>
        <script>
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: '3000' };
            toastr["<?= $_SESSION['toast']['type']; ?>"]("<?= htmlspecialchars($_SESSION['toast']['message'], ENT_QUOTES); ?>");
        </script>
        <?php unset($_SESSION['toast']); ?>
    <?php endif; ?>

    <script src="<?= $base_url ?>assets/js/datatables/datatables.js" id="script-resource-8"></script>
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/datatables/datatables.css" id="style-resource-1">
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/jvectormap/jquery-jvectormap-1.2.2.css" id="style-resource-1">
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/rickshaw/rickshaw.min.css" id="style-resource-2">
    <script src="<?= $base_url ?>assets/js/gsap/TweenMax.min.js" id="script-resource-1"></script>
    <script src="<?= $base_url ?>assets/js/jquery-ui/js/jquery-ui-1.10.3.minimal.min.js" id="script-resource-2"></script>
    <script src="<?= $base_url ?>assets/js/bootstrap.js" id="script-resource-3"></script>
    <script src="<?= $base_url ?>assets/js/joinable.js" id="script-resource-4"></script>
    <script src="<?= $base_url ?>assets/js/resizeable.js" id="script-resource-5"></script>
    <script src="<?= $base_url ?>assets/js/neon-api.js" id="script-resource-6"></script>
    <script src="<?= $base_url ?>assets/js/cookies.min.js" id="script-resource-7"></script>
    <script src="<?= $base_url ?>assets/js/select2/select2.min.js"></script>
    <script src="<?= $base_url ?>assets/js/jvectormap/jquery-jvectormap-1.2.2.min.js" id="script-resource-8"></script>
    <script src="<?= $base_url ?>assets/js/jvectormap/jquery-jvectormap-europe-merc-en.js" id="script-resource-9"></script>
    <script src="<?= $base_url ?>assets/js/neon-chat.js" id="script-resource-16"></script>
    <script src="<?= $base_url ?>assets/js/neon-custom.js" id="script-resource-17"></script>
    <script>
        window.VEHICLE_COMPANY_LABELS = <?= json_encode(vehicle_companies_label_map($obj)) ?>;
    </script>
    <script src="<?= $base_url ?>assets/js/delivery_earnings.js"></script>

    <script type="text/javascript">
        var CAN_UNLOCK_PAID = <?= isSuperAdmin() ? 'true' : 'false' ?>;

        jQuery(document).ready(function ($) {
            /* Export raw numbers via data-order so Excel formulas work. */
            var exportOpts = {
                columns: ':not(:first-child):not(:last-child)',
                orthogonal: 'sort',
                format: {
                    body: function (data, row, column, node) {
                        if (node && node.getAttribute) {
                            var order = node.getAttribute('data-order');
                            if (order !== null && order !== '') {
                                return order;
                            }
                        }
                        if (typeof data === 'string') {
                            return data.replace(/<[^>]*>/g, '').replace(/,/g, '').trim();
                        }
                        return data;
                    }
                }
            };

            var $table4 = jQuery("#table-4");
            $table4.DataTable({
                dom: 'Bfrtip',
                buttons: [
                    {
                        extend: 'copyHtml5',
                        exportOptions: exportOpts
                    },
                    {
                        extend: 'excelHtml5',
                        exportOptions: exportOpts
                    },
                    {
                        extend: 'csvHtml5',
                        exportOptions: exportOpts
                    },
                    {
                        extend: 'pdfHtml5',
                        exportOptions: exportOpts
                    }
                ],
                order: [[9, 'desc'], [10, 'desc']],
                columnDefs: [
                    { orderable: false, targets: [0, 23] }
                ]
            });

            function updateSelectionState() {
                var count = $('.earning-checkbox:checked').length;
                var total = $('.earning-checkbox:not(:disabled)').length;

                $('#selectedCount').text(count + ' selected');
                $('#markPaidBtn, #markUnpaidBtn').prop('disabled', count === 0);
                $('#selectAllEarnings').prop('checked', total > 0 && count === total);
            }

            function setRowStatus($row, status) {
                var label = status == 1
                    ? '<span class="text-success">Paid</span>'
                    : '<span class="text-danger">Unpaid</span>';
                $row.find('.earning-status-cell strong').html(label);
            }

            // Sign button HTML for the Signature column
            function signButtonHtml(id) {
                var url = '<?= $base_url ?>digital_sign?type=delivery&id=' + id;
                return '<a href="' + url + '" class="btn btn-success btn-xs digital-sign-btn" target="_blank">Sign</a>';
            }

            // After Mark as Paid
            function lockRow($row) {
                var id = $row.find('.earning-checkbox').val();

                $row.addClass('earning-row-paid');
                $row.find('.earning-checkbox').prop('checked', false);

                if (!CAN_UNLOCK_PAID) {
                    $row.find('.earning-checkbox').prop('disabled', true);
                    $row.find('td:last').html(
                        '<div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">' +
                        '<span class="label label-success earning-locked-label"><i class="entypo-lock"></i> Locked</span>' +
                        '</div>'
                    );
                }

                setRowStatus($row, 1);
                $row.find('.earning-sign-cell').html(signButtonHtml(id));
            }

            // After Mark as Unpaid (signature cleared on server)
            function unlockRow($row) {
                var id = $row.find('.earning-checkbox').val();

                $row.removeClass('earning-row-paid');
                $row.find('.earning-checkbox').prop('disabled', false);
                $row.find('.earning-sign-cell').html(signButtonHtml(id));
                setRowStatus($row, 0);
            }

            $('#selectAllEarnings').on('change', function () {
                $('.earning-checkbox:not(:disabled)').prop('checked', this.checked);
                updateSelectionState();
            });

            $(document).on('change', '.earning-checkbox', updateSelectionState);

            function updateEarningStatus(status) {
                var ids = $('.earning-checkbox:checked').map(function () {
                    return $(this).val();
                }).get();

                $.post('ajax/update_earning_status', { ids: ids, status: status }, function (res) {
                    if (res === 'denied') {
                        toastr.error('Only Super Admin can unlock paid records.');
                    } else if (res === 'success') {
                        ids.forEach(function (id) {
                            var $row = $('.earning-checkbox[value="' + id + '"]').closest('tr');
                            if (status == 1) {
                                lockRow($row);
                            } else {
                                unlockRow($row);
                            }
                        });
                        updateSelectionState();
                        toastr.success('Status updated successfully!');
                    } else {
                        toastr.error('Update failed!');
                    }
                });
            }

            $('#markPaidBtn').on('click', function () {
                updateEarningStatus(1);
            });

            $('#markUnpaidBtn').on('click', function () {
                updateEarningStatus(0);
            });

            updateSelectionState();
        });
    </script>
</body>

</html>
