<?php
/**
 * Weekly Sign
 * Simple list so staff can open Delivery or Ride rows for a week
 * and send the employee to the digital sign page.
 *
 * Link example:
 *   weekly_sign?week_year=2026&week_number=48&type=all
 */

include('session.php');
include('database.php');
include('includes/delivery_earnings_helper.php');
include('includes/digital_sign_helper.php');

$obj = new Database();

// ---- Current week (ISO) ----
$current_year = (int) date('o');
$current_week = (int) date('W');

// ---- Read filters from URL ----
$filter_year = (int) ($_GET['week_year'] ?? $current_year);
$filter_week = (int) ($_GET['week_number'] ?? $current_week);
$filter_type = trim($_GET['type'] ?? 'all');
$unsigned_only = isset($_GET['unsigned_only']) && $_GET['unsigned_only'] === '1';

// Keep type simple: all / delivery / ride
if ($filter_type !== 'delivery' && $filter_type !== 'ride') {
    $filter_type = 'all';
}

// Fix bad year / week values
if ($filter_year < 2000 || $filter_year > 2100) {
    $filter_year = $current_year;
}

$max_week = iso_weeks_in_year($filter_year);
if ($filter_week < 1 || $filter_week > $max_week) {
    $filter_week = $current_week;
}

list($week_start, $week_end) = iso_week_range($filter_year, $filter_week);
$week_dates_label = week_range_label($week_start, $week_end);

/**
 * Load one earnings table for the selected week.
 * Adds a clear "sign_type" so the Sign button knows delivery vs ride.
 */
function weekly_sign_load_rows($obj, $table, $sign_type, $week_year, $week_number, $unsigned_only)
{
    $where = $table . '.week_year = ' . (int) $week_year
        . ' AND ' . $table . '.week_number = ' . (int) $week_number;

    // Only rows that still need a signature
    if ($unsigned_only) {
        $where .= ' AND (' . $table . '.signature_image IS NULL OR ' . $table . ".signature_image = '')";
    }

    $join = 'LEFT JOIN add_employee_details ON add_employee_details.id = ' . $table . '.employee_id';
    $columns = $table . '.id, '
        . $table . '.total_balance, '
        . $table . '.signature_image, '
        . $table . '.week_start, '
        . $table . '.week_end, '
        . 'add_employee_details.name, '
        . 'add_employee_details.company_name';

    $obj->select($table, $columns, $join, $where, 'add_employee_details.name ASC', null);
    $result = $obj->getResult();

    $rows = array();

    if (empty($result) || !is_array($result)) {
        return $rows;
    }

    foreach ($result as $row) {
        if (empty($row['id'])) {
            continue;
        }

        $row['sign_type'] = $sign_type;
        $rows[] = $row;
    }

    return $rows;
}

// ---- Load Delivery and / or Ride rows ----
$sign_rows = array();

if ($filter_type === 'all' || $filter_type === 'delivery') {
    $delivery_rows = weekly_sign_load_rows(
        $obj,
        'delivery_earnings',
        'delivery',
        $filter_year,
        $filter_week,
        $unsigned_only
    );
    $sign_rows = array_merge($sign_rows, $delivery_rows);
}

if ($filter_type === 'all' || $filter_type === 'ride') {
    $ride_rows = weekly_sign_load_rows(
        $obj,
        'ride_sharing_earnings',
        'ride',
        $filter_year,
        $filter_week,
        $unsigned_only
    );
    $sign_rows = array_merge($sign_rows, $ride_rows);
}

// Sort by employee name so the list is easy to scan
usort($sign_rows, function ($a, $b) {
    $name_a = strtolower($a['name'] ?? '');
    $name_b = strtolower($b['name'] ?? '');

    if ($name_a === $name_b) {
        return 0;
    }

    return ($name_a < $name_b) ? -1 : 1;
});

?>
<!DOCTYPE html>
<html lang="en">
<meta http-equiv="content-type" content="text/html;charset=UTF-8" />

<head>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link rel="icon" href="<?= $base_url ?>assets/images/favicon.ico">
    <title>Weekly Sign | Dhothar International</title>

    <link rel="stylesheet" href="<?= $base_url ?>assets/css/font-icons/entypo/css/entypo.css">
    <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Noto+Sans:400,700,400italic">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/bootstrap.css">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/neon-core.css">
    <?php include('components/head_theme.php'); ?>
    <style>
        .weekly-sign-filter {
            margin-bottom: 18px;
        }

        .weekly-sign-filter .form-control {
            margin-right: 8px;
            margin-bottom: 8px;
            min-width: 120px;
        }

        .weekly-sign-filter .search-input {
            min-width: 220px;
        }

        .weekly-sign-filter label.checkbox-inline {
            margin-right: 12px;
            margin-bottom: 8px;
        }

        .weekly-sign-meta {
            color: #64748b;
            margin: 0 0 14px;
            font-size: 14px;
        }

        .weekly-sign-table .sign-thumb {
            max-width: 120px;
            max-height: 48px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background: #fff;
            object-fit: contain;
        }

        .type-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .type-delivery {
            background: #ecfdf5;
            color: #047857;
        }

        .type-ride {
            background: #eff6ff;
            color: #1d4ed8;
        }

        .weekly-sign-search-wrap {
            margin-bottom: 14px;
        }

        .weekly-sign-search-wrap .search-input {
            min-width: 260px;
            max-width: 360px;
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

            <h3>Weekly Sign</h3>
            <p class="weekly-sign-meta">
                Week <?= (int) $filter_week; ?> / <?= (int) $filter_year; ?>
                <?php if ($week_dates_label !== ''): ?>
                    — <?= htmlspecialchars($week_dates_label); ?>
                <?php endif; ?>
            </p>

            <!-- FILTER -->
            <form method="get" action="weekly_sign" class="form-inline weekly-sign-filter">
                <label class="control-label" style="margin-right: 8px;">Filter</label>

                <select name="week_year" class="form-control">
                    <?= year_options_html($filter_year, $current_year); ?>
                </select>

                <select name="week_number" class="form-control">
                    <?= week_options_html($filter_week, $filter_year, false); ?>
                </select>

                <select name="type" class="form-control">
                    <option value="all" <?= $filter_type === 'all' ? 'selected' : ''; ?>>All (Delivery + Ride)</option>
                    <option value="delivery" <?= $filter_type === 'delivery' ? 'selected' : ''; ?>>Delivery only</option>
                    <option value="ride" <?= $filter_type === 'ride' ? 'selected' : ''; ?>>Ride only</option>
                </select>

                <label class="checkbox-inline">
                    <input type="checkbox" name="unsigned_only" value="1" <?= $unsigned_only ? 'checked' : ''; ?>>
                    Unsigned only
                </label>

                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a href="weekly_sign" class="btn btn-default btn-sm">Current week</a>
            </form>

            <!-- Live search (filters the table as you type) -->
            <div class="form-inline weekly-sign-search-wrap">
                <label class="control-label" style="margin-right: 8px;">Search</label>
                <input type="text"
                    id="tableSearch"
                    class="form-control search-input"
                    placeholder="Type employee or company name..."
                    autocomplete="off">
            </div>

            <!-- LIST -->
            <div class="table-responsive">
                <table class="table table-bordered table-hover weekly-sign-table" id="weeklySignTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Employee</th>
                            <th>Company</th>
                            <th>Type</th>
                            <th>Total amount</th>
                            <th>Sign</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sign_rows)): ?>
                            <tr class="empty-week-row">
                                <td colspan="6" class="text-center">No earnings found for this week.</td>
                            </tr>
                        <?php else: ?>
                            <?php
                            $sno = 1;
                            foreach ($sign_rows as $row) {
                                $sign_type = $row['sign_type'];
                                $type_label = ($sign_type === 'ride') ? 'Ride Sharing' : 'Delivery';
                                $type_class = ($sign_type === 'ride') ? 'type-ride' : 'type-delivery';
                                $amount = (float) ($row['total_balance'] ?? 0);
                                $employee_name = $row['name'] ?? '';
                                $company_name = $row['company_name'] ?? '';
                                ?>
                                <tr class="sign-data-row"
                                    data-employee="<?= htmlspecialchars(strtolower($employee_name)); ?>"
                                    data-company="<?= htmlspecialchars(strtolower($company_name)); ?>">
                                    <td><?= $sno++; ?></td>
                                    <td><?= htmlspecialchars($employee_name); ?></td>
                                    <td><?= htmlspecialchars($company_name); ?></td>
                                    <td>
                                        <span class="type-badge <?= $type_class; ?>">
                                            <?= htmlspecialchars($type_label); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong<?= $amount < 0 ? ' style="color:#c62828;"' : ''; ?>>
                                            <?= num_display($amount); ?>
                                        </strong>
                                    </td>
                                    <td>
                                        <?= digital_sign_cell_html(
                                            $base_url,
                                            $sign_type,
                                            $row['id'],
                                            $row['signature_image'] ?? ''
                                        ); ?>
                                    </td>
                                </tr>
                                <?php
                            }
                            ?>
                            <tr id="noSearchMatchRow" style="display:none;">
                                <td colspan="6" class="text-center">No matching employee or company.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php include('components/footer.php'); ?>
        </div>
    </div>

    <script>
    // Simple live search: show/hide table rows while typing
    (function () {
        var searchBox = document.getElementById('tableSearch');
        var noMatchRow = document.getElementById('noSearchMatchRow');

        if (!searchBox) {
            return;
        }

        searchBox.addEventListener('keyup', function () {
            var text = searchBox.value.toLowerCase().trim();
            var rows = document.querySelectorAll('#weeklySignTable tbody tr.sign-data-row');
            var visibleCount = 0;

            for (var i = 0; i < rows.length; i++) {
                var row = rows[i];
                var employee = row.getAttribute('data-employee') || '';
                var company = row.getAttribute('data-company') || '';
                var match = (text === '') || employee.indexOf(text) !== -1 || company.indexOf(text) !== -1;

                row.style.display = match ? '' : 'none';

                if (match) {
                    visibleCount++;
                }
            }

            if (noMatchRow) {
                noMatchRow.style.display = (rows.length > 0 && visibleCount === 0) ? '' : 'none';
            }
        });
    })();
    </script>
</body>
</html>
