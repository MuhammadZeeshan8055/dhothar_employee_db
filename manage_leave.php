<?php

include('session.php');
include('database.php');
include('includes/leave_helper.php');

$obj = new Database();

// Make sure table exists + update Active/Leave status
leave_ensure_table($obj);
leave_update_all_status($obj);

// ---------------------------
// SAVE LEAVE
// ---------------------------
if (isset($_POST['save_leave'])) {

    $employee_id = (int) $_POST['employee_id'];
    $reason = trim($_POST['reason']);
    $from_dates = $_POST['leave_from'];
    $to_dates = $_POST['leave_to'];

    // Check employee selected
    if ($employee_id <= 0) {
        leave_toast('error', 'Please select an employee.');
    }

    // Check employee exists
    $obj->select('add_employee_details', 'id', null, "id = $employee_id");
    $emp_rows = $obj->getResult();

    if (empty($emp_rows)) {
        leave_toast('error', 'Selected employee was not found.');
    }

    // Collect valid date rows
    $ranges = array();
    $total = count($from_dates);

    for ($i = 0; $i < $total; $i++) {

        $from = trim($from_dates[$i]);
        $to = trim($to_dates[$i]);

        // Skip empty row
        if ($from == '' && $to == '') {
            continue;
        }

        // Both dates required
        if ($from == '' || $to == '') {
            leave_toast('error', 'Each leave row needs both From and To dates.');
        }

        // From cannot be after To
        if ($from > $to) {
            leave_toast('error', 'Leave From date cannot be after To date.');
        }

        $ranges[] = array(
            'from' => $from,
            'to' => $to
        );
    }

    if (count($ranges) == 0) {
        leave_toast('error', 'Add at least one leave date range.');
    }

    // Insert each date range
    $now = date('Y-m-d H:i:s');
    $saved = 0;

    foreach ($ranges as $range) {

        $data = array(
            'employee_id' => $employee_id,
            'leave_from' => $obj->escape($range['from']),
            'leave_to' => $obj->escape($range['to']),
            'reason' => $obj->escape($reason),
            'created_at' => $now,
            'updated_at' => $now
        );

        $ok = $obj->insert('employee_leave', $data);

        if ($ok) {
            $saved = $saved + 1;
        }
    }

    // Update this employee status (Active / Leave)
    leave_update_employee_status($obj, $employee_id);

    if ($saved > 0) {
        leave_toast('success', $saved . ' leave period(s) saved successfully.');
    }

    leave_toast('error', 'Failed to save leave. Please try again.');
}

// ---------------------------
// DELETE LEAVE
// ---------------------------
if (isset($_GET['delete'])) {

    $id = (int) $_GET['delete'];

    if ($id > 0) {

        // Get employee id before delete (for status update)
        $obj->select('employee_leave', '*', null, "id = $id");
        $rows = $obj->getResult();
        $employee_id = 0;

        if (!empty($rows)) {
            $employee_id = (int) $rows[0]['employee_id'];
        }

        $deleted = $obj->delete('employee_leave', "id = $id");

        if ($deleted) {
            if ($employee_id > 0) {
                leave_update_employee_status($obj, $employee_id);
            }
            leave_toast('success', 'Leave record deleted.');
        }

        leave_toast('error', 'Failed to delete leave record.');
    }
}

// Load tables
$current_leaves = leave_get_today($obj);
$all_leaves = leave_get_all($obj);

?>
<!DOCTYPE html>
<html lang="en">
<meta http-equiv="content-type" content="text/html;charset=UTF-8" />

<head>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Dhothar International" />
    <link rel="icon" href="<?= $base_url ?>assets/images/favicon.ico">
    <title>Employee Leave | Dhothar International</title>

    <link rel="stylesheet" href="<?= $base_url ?>assets/css/font-icons/entypo/css/entypo.css">
    <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Noto+Sans:400,700,400italic">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/bootstrap.css">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/neon-core.css">
    <?php include('components/head_theme.php'); ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">

    <script src="<?= $base_url ?>assets/js/jquery-1.11.3.min.js"></script>

    <style>
        .page-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        .leave-form-box {
            background: #f9f9f9;
            border: 1px solid #e5e5e5;
            padding: 18px;
            margin-bottom: 24px;
            border-radius: 4px;
        }

        .leave-range-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: flex-end;
            margin-bottom: 12px;
            padding: 12px;
            background: #fff;
            border: 1px solid #e8e8e8;
            border-radius: 4px;
        }

        .leave-range-row .form-group {
            margin-bottom: 0;
            min-width: 180px;
            flex: 1;
        }

        .badge-on-leave {
            background: #f39c12;
            color: #fff;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-upcoming {
            background: #3498db;
            color: #fff;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-completed {
            background: #95a5a6;
            color: #fff;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .section-title {
            margin-top: 28px;
            margin-bottom: 12px;
        }

        tr.row-on-leave > td {
            background: #fff8e8 !important;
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

        <div class="page-header-row">
            <h3>
                <i class="entypo-calendar"></i>
                Employee Leave
            </h3>
        </div>

        <!-- ADD LEAVE FORM -->
        <div class="leave-form-box">
            <h4 style="margin-top:0;">Add Leave</h4>

            <form method="post" action="">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Select Employee</label>
                            <select name="employee_id" class="form-control" required>
                                <option value="">-- Select Employee --</option>
                                <?= leave_employee_options($obj) ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Reason (optional)</label>
                            <input type="text" name="reason" class="form-control"
                                   placeholder="e.g. Family visit / Medical">
                        </div>
                    </div>
                </div>

                <label style="margin-bottom:8px;">Leave Dates</label>
                <div id="leave-ranges">
                    <div class="leave-range-row">
                        <div class="form-group">
                            <label>From</label>
                            <input type="date" name="leave_from[]" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>To</label>
                            <input type="date" name="leave_to[]" class="form-control" required>
                        </div>
                        <button type="button" class="btn btn-danger btn-sm remove-range" style="display:none;">
                            Remove
                        </button>
                    </div>
                </div>

                <div style="margin: 10px 0 16px;">
                    <button type="button" id="add-range" class="btn btn-default btn-sm">
                        <span class="entypo-plus"></span> Add More Dates
                    </button>
                </div>

                <button type="submit" name="save_leave" class="btn btn-blue btn-sm">
                    Save Leave
                </button>
            </form>
        </div>

        <!-- CURRENTLY ON LEAVE -->
        <h4 class="section-title">
            Currently On Leave
            <small class="text-muted">(<?= count($current_leaves) ?>)</small>
        </h4>

        <table class="table table-bordered table-hover">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Batch No</th>
                    <th>Employee</th>
                    <th>Company</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Reason</th>
                    <th>Status</th>
                    <th style="width:90px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($current_leaves)) { ?>
                    <tr>
                        <td colspan="9" class="text-center">No employees are on leave today.</td>
                    </tr>
                <?php } else { ?>
                    <?php
                    $sno = 1;
                    foreach ($current_leaves as $leave) {
                        ?>
                        <tr class="row-on-leave">
                            <td><?php echo $sno++; ?></td>
                            <td><?php echo htmlspecialchars($leave['batch_number']); ?></td>
                            <td><?php echo htmlspecialchars($leave['name']); ?></td>
                            <td><?php echo htmlspecialchars($leave['company_name']); ?></td>
                            <td><?php echo formatDate($leave['leave_from']); ?></td>
                            <td><?php echo formatDate($leave['leave_to']); ?></td>
                            <td><?php echo htmlspecialchars($leave['reason']); ?></td>
                            <td><span class="badge-on-leave">On Leave</span></td>
                            <td>
                                <a href="manage_leave?delete=<?php echo (int) $leave['id']; ?>"
                                   class="btn btn-danger btn-xs"
                                   onclick="return confirm('Delete this leave record?');">Delete</a>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } ?>
            </tbody>
        </table>

        <!-- ALL LEAVE RECORDS -->
        <h4 class="section-title">
            All Leave Records
            <small class="text-muted">(<?= count($all_leaves) ?>)</small>
        </h4>

        <table class="table table-bordered table-hover">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Batch No</th>
                    <th>Employee</th>
                    <th>Company</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Reason</th>
                    <th>Status</th>
                    <th style="width:90px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($all_leaves)) { ?>
                    <tr>
                        <td colspan="9" class="text-center">No leave records yet. Add leave above.</td>
                    </tr>
                <?php } else { ?>
                    <?php
                    $sno = 1;
                    foreach ($all_leaves as $leave) {
                        $status_text = leave_status_text($leave['leave_from'], $leave['leave_to']);
                        $status_class = leave_status_class($status_text);

                        $row_class = '';
                        if ($status_text == 'On Leave') {
                            $row_class = 'row-on-leave';
                        }
                        ?>
                        <tr class="<?php echo $row_class; ?>">
                            <td><?php echo $sno++; ?></td>
                            <td><?php echo htmlspecialchars($leave['batch_number']); ?></td>
                            <td><?php echo htmlspecialchars($leave['name']); ?></td>
                            <td><?php echo htmlspecialchars($leave['company_name']); ?></td>
                            <td><?php echo formatDate($leave['leave_from']); ?></td>
                            <td><?php echo formatDate($leave['leave_to']); ?></td>
                            <td><?php echo htmlspecialchars($leave['reason']); ?></td>
                            <td>
                                <span class="<?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($status_text); ?>
                                </span>
                            </td>
                            <td>
                                <a href="manage_leave?delete=<?php echo (int) $leave['id']; ?>"
                                   class="btn btn-danger btn-xs"
                                   onclick="return confirm('Delete this leave record?');">Delete</a>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } ?>
            </tbody>
        </table>

        <?php include('components/footer.php'); ?>
    </div>
</div>

<script src="<?= $base_url ?>assets/js/gsap/TweenMax.min.js"></script>
<script src="<?= $base_url ?>assets/js/jquery-ui/js/jquery-ui-1.10.3.minimal.min.js"></script>
<script src="<?= $base_url ?>assets/js/bootstrap.js"></script>
<script src="<?= $base_url ?>assets/js/joinable.js"></script>
<script src="<?= $base_url ?>assets/js/resizeable.js"></script>
<script src="<?= $base_url ?>assets/js/neon-api.js"></script>
<script src="<?= $base_url ?>assets/js/cookies.min.js"></script>
<script src="<?= $base_url ?>assets/js/neon-custom.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

<script>
    // Show/hide Remove button
    function showHideRemove() {
        var total = $('#leave-ranges .leave-range-row').length;

        if (total > 1) {
            $('.remove-range').show();
        } else {
            $('.remove-range').hide();
        }
    }

    // Add more From/To date rows
    $('#add-range').on('click', function () {
        var row = $('#leave-ranges .leave-range-row').first().clone();
        row.find('input').val('');
        $('#leave-ranges').append(row);
        showHideRemove();
    });

    // Remove one date row
    $(document).on('click', '.remove-range', function () {
        var total = $('#leave-ranges .leave-range-row').length;

        if (total <= 1) {
            return;
        }

        $(this).closest('.leave-range-row').remove();
        showHideRemove();
    });

    showHideRemove();
</script>

<?php if (isset($_SESSION['toast'])) { ?>
    <script>
        toastr.options = {
            closeButton: true,
            progressBar: true,
            positionClass: 'toast-top-right',
            timeOut: '3000'
        };
        toastr["<?= $_SESSION['toast']['type'] ?>"]("<?= htmlspecialchars($_SESSION['toast']['message'], ENT_QUOTES) ?>");
    </script>
    <?php unset($_SESSION['toast']); ?>
<?php } ?>

</body>
</html>
