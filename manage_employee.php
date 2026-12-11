<?php

include('session.php');
include('database.php');
include('includes/batch_number_helper.php');
include('includes/companies_helper.php');

$obj = new Database();

// Ensure column exists + assign batch numbers by joining date
batch_number_rebuild($obj);

$filter_company = trim($_GET['filter_company'] ?? '');
$where = null;
if ($filter_company !== '') {
    $where = "company_name = '" . $obj->escape($filter_company) . "'";
}

$obj->select("add_employee_details", "*", null, $where, "date_joining ASC, id ASC");
$employees = $obj->getResult();
if (!is_array($employees)) {
    $employees = [];
}

?>
<!DOCTYPE html>
<html lang="en">
<!-- Added by HTTrack -->
<meta http-equiv="content-type" content="text/html;charset=UTF-8" />
<!-- /Added by HTTrack -->

<head>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Dhothar International" />
    <meta name="author" content="Laborator.co" />
    <link rel="icon" href="<?= $base_url ?>assets/images/favicon.ico">
    <title>Dhothar International Employee DB | Dashboard</title>

    <link rel="stylesheet" href="<?= $base_url ?>assets/css/font-icons/entypo/css/entypo.css" id="style-resource-2">
    <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Noto+Sans:400,700,400italic"
        id="style-resource-3">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/bootstrap.css" id="style-resource-4">
    <link rel="stylesheet" href="<?= $base_url ?>assets/css/neon-core.css" id="style-resource-5">
    <?php include('components/head_theme.php'); ?>

    <script src="<?= $base_url ?>assets/js/jquery-1.11.3.min.js"></script>

    <style>
        .avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #ddd;
            background: #f0f0f0;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .4px;
        }

        .badge-inactive {
            background: #e74c3c;
            color: #fff;
        }

        .badge-active {
            background: #27ae60;
            color: #fff;
        }

        .badge-leave {
            background: #f39c12;
            color: #fff;
        }

        .page-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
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
                    <span class="entypo-users"></span>
                    Manage Employees
                    <small class="text-muted">((<?= count($employees); ?> total) total)</small>
                </h3>
                <a href="add_employee.php" class="btn btn-success btn-sm">
                    <span class="entypo-plus-circled"></span> Add Employee
                </a>
            </div>

            <hr />

            <div class="row" style="margin-bottom: 15px;">
                <div class="col-md-12">
                    <form method="get" action="manage_employee" class="form-inline">
                        <label class="control-label" style="margin-right: 8px;">Company</label>
                        <select name="filter_company" class="form-control" style="margin-right: 8px; min-width: 260px;">
                            <option value="">All Companies</option>
                            <?= companies_options_html($obj, $filter_company) ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm" style="margin-right: 6px;">Apply</button>
                        <a href="manage_employee" class="btn btn-default btn-sm">Clear</a>
                    </form>
                </div>
            </div>

            <h3>Exporting Table Data<?= $filter_company !== '' ? ' — ' . htmlspecialchars($filter_company) : ''; ?></h3>
            <br />
            <script type="text/javascript">
                jQuery(document).ready(function ($) {
                    // Export all employee form fields; skip Profile Pic + Action
                    var exportOpts = {
                        columns: ':not(.no-export)',
                        format: {
                            body: function (data) {
                                if (typeof data === 'string') {
                                    return data.replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
                                }
                                return data;
                            }
                        }
                    };

                    var $table4 = jQuery("#table-4");
                    $table4.DataTable({
                        dom: 'Bfrtip',
                        buttons: [
                            { extend: 'copyHtml5', exportOptions: exportOpts },
                            { extend: 'excelHtml5', exportOptions: exportOpts, title: 'Employees' },
                            { extend: 'csvHtml5', exportOptions: exportOpts },
                            { extend: 'pdfHtml5', exportOptions: exportOpts, orientation: 'landscape', pageSize: 'A3' }
                        ],
                        // Keep the on-screen table focused; full details still go to Excel
                        columnDefs: [
                            {
                                targets: 'extra-col',
                                visible: false
                            },
                            {
                                targets: -1,
                                orderable: false
                            }
                        ]
                    });
                });
            </script>
            <table class="table table-bordered datatable table-3" id="table-4">
                <thead>
                    <tr>
                        <th>S.no</th>
                        <th>Batch No</th>
                        <th>Name</th>
                        <th>Company Name</th>
                        <th>Designation</th>
                        <th>Passport No</th>
                        <th>Nationality</th>
                        <th>Contract Type</th>
                        <th>Date Joining</th>
                        <th class="extra-col">Date of Birth</th>
                        <th class="extra-col">Address</th>
                        <th class="extra-col">Work Permit Date</th>
                        <th class="extra-col">Work Permit No</th>
                        <th class="extra-col">Contract No</th>
                        <th class="extra-col">Passport Issue Date</th>
                        <th class="extra-col">Passport Expiry Date</th>
                        <th class="extra-col">TRC No</th>
                        <th class="extra-col">CNP</th>
                        <th class="extra-col">TRC Expiry</th>
                        <th class="extra-col">Driving License</th>
                        <th class="extra-col">Driving License Type</th>
                        <th class="extra-col">License Issue Date</th>
                        <th class="extra-col">License Expiry</th>
                        <th class="extra-col">Gross Salary</th>
                        <th class="extra-col">Net Salary</th>
                        <th class="extra-col">IBAN</th>
                        <th class="extra-col">Bank Name</th>
                        <th>Status</th>
                        <th class="extra-col">Work Type</th>
                        <th class="no-export">Profile Pic</th>
                        <th class="no-export">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $sno = 1;
                    foreach ($employees as $emp) {
                        $contract = $emp['type_of_contract'] ?? '';
                        if ($contract === 'full_time') {
                            $contract_label = 'Full Time';
                        } elseif ($contract === 'part_time') {
                            $contract_label = 'Part Time';
                        } elseif ($contract === 'contract') {
                            $contract_label = 'Contract';
                        } else {
                            $contract_label = $contract;
                        }

                        $work_type = $emp['work_type'] ?? '';
                        if ($work_type === 'food_delivery') {
                            $work_type_label = 'Food Delivery';
                        } elseif ($work_type === 'ridesharing') {
                            $work_type_label = 'Ridesharing';
                        } elseif ($work_type === 'others') {
                            $work_type_label = 'Others';
                        } else {
                            $work_type_label = $work_type;
                        }
                        ?>
                        <tr>
                            <td><?php echo $sno++; ?></td>
                            <td><?php echo htmlspecialchars($emp['batch_number'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['name'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['company_name'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['designation'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['passport_no'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['nationality'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($contract_label); ?></td>
                            <td><?php echo formatDate($emp['date_joining'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['date_of_birth'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['address'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['work_permit_date'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['work_permit_no'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['contract_no'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['passport_issue_date'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['passport_expiry_date'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['trc_no'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['cnp'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['trc_expiry'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['driving_license'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['driving_license_type'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['license_issue_date'] ?? ''); ?></td>
                            <td><?php echo formatDate($emp['license_expiry'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['gross_salary'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['net_salary'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['iban'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($emp['bank_name'] ?? ''); ?></td>
                            <td>
                                <?php if (($emp['status'] ?? '') == 1): ?>
                                    <span class="badge badge-active">Active</span>
                                <?php elseif (($emp['status'] ?? '') == 2): ?>
                                    <span class="badge badge-leave">Leave</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($work_type_label); ?></td>
                            <td style="text-align: center;">
                                <?php if (!empty($emp['profile_pic'])) { ?>
                                    <img src="<?= $base_url ?>uploads/<?php echo htmlspecialchars($emp['profile_pic']); ?>" class="avatar"
                                        loading="lazy" decoding="async" width="50" height="50" style="border-radius:50%;">
                                <?php } else { ?>
                                    <img src="https://via.placeholder.com/50" width="50" height="50" style="border-radius:50%;">
                                <?php } ?>
                            </td>
                            <td>
                                <div style="display:flex; gap:10px;">
                                    <a href="employee_edit?id=<?php echo $emp['id']; ?>"
                                        class="btn btn-primary btn-sm edit-btn">
                                        <span class="entypo-pencil"></span>
                                        Edit
                                    </a>
                                    <button class="btn btn-danger btn-sm delete-btn" data-id="<?= $emp['id']; ?>">
                                        <span class="entypo-trash"></span>
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>

            </table>
            <br />



            <?php include('components/footer.php'); ?>


        </div>



    </div>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

    <?php if (isset($_SESSION['toast'])) { ?>
        <script>
            toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": "toast-top-right",
                "timeOut": "3000"
            };

            toastr["<?= $_SESSION['toast']['type'] ?>"]("<?= $_SESSION['toast']['message'] ?>");
        </script>
        <?php unset($_SESSION['toast']);
    } ?>

    <script src="<?= $base_url ?>assets/js/datatables/datatables.js" id="script-resource-8"></script>
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/datatables/datatables.css" id="style-resource-1">
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/jvectormap/jquery-jvectormap-1.2.2.css"
        id="style-resource-1">
    <link rel="stylesheet" href="<?= $base_url ?>assets/js/rickshaw/rickshaw.min.css" id="style-resource-2">
    <script src="<?= $base_url ?>assets/js/gsap/TweenMax.min.js" id="script-resource-1"></script>
    <script src="<?= $base_url ?>assets/js/jquery-ui/js/jquery-ui-1.10.3.minimal.min.js"
        id="script-resource-2"></script>
    <script src="<?= $base_url ?>assets/js/bootstrap.js" id="script-resource-3"></script>
    <script src="<?= $base_url ?>assets/js/joinable.js" id="script-resource-4"></script>
    <script src="<?= $base_url ?>assets/js/resizeable.js" id="script-resource-5"></script>
    <script src="<?= $base_url ?>assets/js/neon-api.js" id="script-resource-6"></script>
    <script src="<?= $base_url ?>assets/js/cookies.min.js" id="script-resource-7"></script>
    <script src="<?= $base_url ?>assets/js/jvectormap/jquery-jvectormap-1.2.2.min.js" id="script-resource-8"></script>
    <script src="<?= $base_url ?>assets/js/jvectormap/jquery-jvectormap-europe-merc-en.js"
        id="script-resource-9"></script>

    <script src="<?= $base_url ?>assets/js/neon-chat.js" id="script-resource-16"></script>
    <script src="<?= $base_url ?>assets/js/neon-custom.js" id="script-resource-17"></script>


    <script>
        $(document).ready(function () {

            $(document).on('click', '.delete-btn', function () {

                let id = $(this).data('id');
                let row = $(this).closest('tr');

                if (confirm("Are you sure you want to delete this employee?")) {

                    $.ajax({
                        url: 'ajax/delete_employee',
                        type: 'POST',
                        data: {
                            id: id
                        },
                        success: function (response) {

                            if (response == 'success') {
                                row.fadeOut(500, function () {
                                    $(this).remove();
                                });

                                toastr.success("Employee deleted successfully!");
                            } else {
                                toastr.error("Delete failed!");
                            }
                        }
                    });

                }

            });

        });
    </script>

    <script>
        function previewImg(e) {
            const img = document.getElementById('preview');
            img.src = URL.createObjectURL(e.target.files[0]);
            img.style.display = 'block';
        }
    </script>
    
</body>

</html>