<?php

include('session.php');
include('database.php');
include('includes/companies_helper.php');
include('includes/batch_number_helper.php');

$obj = new Database();
batch_number_ensure_column($obj);

if (isset($_GET['id'])) {
    $id = $_GET['id'];

    $obj->select("add_employee_details", "*", null, "id = $id");
    $emp = $obj->getResult()[0];
}


if (isset($_POST['update_employee'])) {

    $id = $_POST['id'];
    $passport_no = trim($_POST['passport_no'] ?? '');

    // Unique passport check (allow same number on this employee)
    if ($passport_no !== '') {
        $safe = addslashes($passport_no);
        $id = (int) $id;
        $exists = (int) $obj->count('add_employee_details', '*', "passport_no = '$safe' AND id != $id");
        if ($exists > 0) {
            $_SESSION['toast'] = [
                'type' => 'error',
                'message' => 'Passport number already exists.'
            ];
            header('Location: employee_edit.php?id=' . $id);
            exit;
        }
    }

    // PROFILE IMAGE HANDLE
    $profile_pic = $_POST['old_profile_pic'] ?? "";

    if (!empty($_FILES['profile_pic']['name'])) {

        $target_dir = "uploads/";

        $original = $_FILES["profile_pic"]["name"];
        $ext = pathinfo($original, PATHINFO_EXTENSION);

        $base = pathinfo($original, PATHINFO_FILENAME);
        $base = preg_replace("/[^a-zA-Z0-9]/", "_", $base);

        $file_name = time() . "_" . $base . "." . $ext;
        $upload_path = $target_dir . $file_name;

        if (move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $upload_path)) {

            if (!empty($_POST['old_profile_pic'])) {
                $old_path = $target_dir . $_POST['old_profile_pic'];

                if (file_exists($old_path)) {
                    unlink($old_path);
                }
            }

            $profile_pic = $file_name;
        }
    }

    // DATA ARRAY
    $data = array(

        "name" => $_POST['name'],
        "company_name" => $_POST['company_name'],
        "designation" => $_POST['designation'],
        "date_of_birth" => $_POST['date_of_birth'],

        "work_permit_date" => $_POST['work_permit_date'],
        "work_permit_no" => $_POST['work_permit_no'],
        "date_joining" => $_POST['date_joining'],

        "address" => $_POST['address'],
        "type_of_contract" => $_POST['type_of_contract'],
        "contract_no" => $_POST['contract_no'],

        "nationality" => $_POST['nationality'],

        "passport_no" => $_POST['passport_no'],
        "passport_issue_date" => $_POST['passport_issue_date'],
        "passport_expiry_date" => $_POST['passport_expiry_date'],

        "trc_no" => $_POST['trc_no'],
        "cnp" => $_POST['cnp'],
        "trc_expiry" => $_POST['trc_expiry'],

        "driving_license" => $_POST['driving_license'],
        "driving_license_type" => $_POST['driving_license_type'],
        "license_issue_date" => $_POST['license_issue_date'],
        "license_expiry" => $_POST['license_expiry'],

        "gross_salary" => $_POST['gross_salary'],
        "net_salary" => $_POST['net_salary'],

        "iban" => $_POST['iban'],
        "bank_name" => $_POST['bank_name'],

        "status" => $_POST['status'],
        // Keep work_type even on Leave so Delivery / Ridesharing history stays linked
        "work_type" => $_POST['work_type'] ?? '',

        "profile_pic" => $profile_pic
    );

    $old_company = $_POST['old_company_name'] ?? '';
    $new_company = $_POST['company_name'] ?? '';

    $obj->update("add_employee_details", $data, "id=$id");

    // Re-number by joining date (old + new company if changed)
    $map = batch_number_company_map();
    if (isset($map[$new_company])) {
        batch_number_rebuild($obj, $new_company);
    } else {
        batch_number_clear_employee($obj, $id);
    }
    if ($old_company !== '' && $old_company !== $new_company && isset($map[$old_company])) {
        batch_number_rebuild($obj, $old_company);
    }

    $_SESSION['toast'] = [
        'type' => 'success',
        'message' => 'Employee updated successfully!'
    ];

    header("Location: manage_employee.php");
    exit;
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
</head>

<body class="page-body">
    <div class="page-container">
        <div class="sidebar-menu">

            <?php include('components/sidebar.php'); ?>


        </div>
        <div class="main-content">


            <?php include('components/header.php'); ?>


            <hr />


            <div class="row">
                <div class="col-md-12">
                    <div class="panel panel-primary" data-collapsed="0">
                        <div class="panel-heading">
                            <div class="panel-title">
                                Update Form
                            </div>
                        </div>
                        <div class="panel-body">
                            <div class="row">
                                <form action="employee_edit" method="post" enctype="multipart/form-data">

                                    <div class="row">
                                        <div class="col-md-3 text-center profile-upload">
                                            <label class="control-label">Profile Pic</label>

                                            <div class="avatar-wrapper">
                                                <img id="preview" src="<?= !empty($emp['profile_pic'])
                                                                            ? $base_url . 'uploads/' . $emp['profile_pic']
                                                                            : 'https://via.placeholder.com/120x120?text=Photo' ?>">

                                                <input type="hidden" name="old_profile_pic"
                                                    value="<?= $emp['profile_pic'] ?>">
                                            </div>

                                            <input type="file" name="profile_pic" class="form-control" accept="image/*"
                                                onchange="previewImg(event)">
                                        </div>

                                        <style>
                                            .profile-upload {
                                                text-align: center;
                                            }

                                            .avatar-wrapper {
                                                width: 120px;
                                                height: 120px;
                                                margin: 5px auto 10px;
                                                border-radius: 50%;
                                                overflow: hidden;
                                                border: 3px solid #e9ecef;
                                                box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
                                                background: #f8f9fa;
                                                transition: 0.3s ease;
                                            }

                                            .avatar-wrapper:hover {
                                                transform: scale(1.05);
                                                box-shadow: 0 12px 28px rgba(0, 0, 0, 0.18);
                                            }

                                            .avatar-wrapper img {
                                                width: 100%;
                                                height: 100%;
                                                object-fit: cover;
                                            }
                                        </style>
                                        <div class="col-md-1"></div>

                                        <div class="col-md-6">

                                            <input type="hidden" name="id" value="<?= $emp['id'] ?>">
                                            <input type="hidden" name="old_company_name"
                                                value="<?= htmlspecialchars($emp['company_name'] ?? '') ?>">

                                            <div class="col-md-12">
                                                <label class="control-label">Name</label>
                                                <input type="text" name="name" class="form-control"
                                                    value="<?= $emp['name'] ?>" required>
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Company Name</label>
                                                <select name="company_name" class="form-control" required>
                                                    <option value="">--Select Company--</option>
                                                    <?= companies_options_html($obj, $emp['company_name'] ?? '') ?>
                                                </select>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Batch Number</label>
                                                <input type="text" class="form-control" readonly
                                                    value="<?= htmlspecialchars($emp['batch_number'] ?? '') ?>"
                                                    placeholder="Assigned by joining date">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-12">
                                                <label class="control-label">Designation</label>
                                                <input type="text" name="designation" class="form-control"
                                                    value="<?= $emp['designation'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Work Permit Date</label>
                                                <input type="date" name="work_permit_date" class="form-control"
                                                    value="<?= $emp['work_permit_date'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Work Permit No</label>
                                                <input type="text" name="work_permit_no" class="form-control"
                                                    value="<?= $emp['work_permit_no'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Address</label>
                                                <input type="text" name="address" class="form-control"
                                                    value="<?= $emp['address'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Date of Birth</label>
                                                <input type="date" name="date_of_birth" class="form-control"
                                                    value="<?= $emp['date_of_birth'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Type of Contract</label>
                                                <select name="type_of_contract" class="form-control">
                                                    <option value="">--Select Contract Type--</option>
                                                    <option value="full_time" <?= ($emp['type_of_contract'] == 'full_time') ? 'selected' : '' ?>>Full Time</option>
                                                    <option value="part_time" <?= ($emp['type_of_contract'] == 'part_time') ? 'selected' : '' ?>>Part Time</option>
                                                    <option value="contract" <?= ($emp['type_of_contract'] == 'contract') ? 'selected' : '' ?>>Contract</option>
                                                </select>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Contract No</label>
                                                <input type="text" name="contract_no" class="form-control"
                                                    value="<?= $emp['contract_no'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Date of Joining</label>
                                                <input type="date" name="date_joining" class="form-control"
                                                    value="<?= $emp['date_joining'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Nationality</label>
                                                <input type="text" name="nationality" class="form-control"
                                                    value="<?= $emp['nationality'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Passport No</label>
                                                <input type="text" name="passport_no" id="passport_no" class="form-control"
                                                    value="<?= htmlspecialchars($emp['passport_no'] ?? ''); ?>">
                                                <small id="passport_no_msg" class="text-danger" style="display:none;"></small>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Passport Issue Date</label>
                                                <input type="date" name="passport_issue_date" class="form-control"
                                                    value="<?= $emp['passport_issue_date'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Passport Expiry Date</label>
                                                <input type="date" name="passport_expiry_date" class="form-control"
                                                    value="<?= $emp['passport_expiry_date'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">TRC No</label>
                                                <input type="text" name="trc_no" class="form-control"
                                                    value="<?= $emp['trc_no'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">CNP</label>
                                                <input type="text" name="cnp" class="form-control"
                                                    value="<?= $emp['cnp'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">TRC Expiry</label>
                                                <input type="date" name="trc_expiry" class="form-control"
                                                    value="<?= $emp['trc_expiry'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Driving License</label>
                                                <input type="text" name="driving_license" class="form-control"
                                                    value="<?= $emp['driving_license'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Driving License Type</label>
                                                <input type="text" name="driving_license_type" class="form-control"
                                                    value="<?= $emp['driving_license_type'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">License Issue Date</label>
                                                <input type="date" name="license_issue_date" class="form-control"
                                                    value="<?= $emp['license_issue_date'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">License Expiry</label>
                                                <input type="date" name="license_expiry" class="form-control"
                                                    value="<?= $emp['license_expiry'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Gross Salary</label>
                                                <input type="number" name="gross_salary" class="form-control"
                                                    value="<?= $emp['gross_salary'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Net Salary</label>
                                                <input type="number" name="net_salary" class="form-control"
                                                    value="<?= $emp['net_salary'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">IBAN</label>
                                                <input type="text" name="iban" class="form-control"
                                                    value="<?= $emp['iban'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="control-label">Bank Name</label>
                                                <input type="text" name="bank_name" class="form-control"
                                                    value="<?= $emp['bank_name'] ?>">
                                            </div>
                                            <div class="clear"></div><br>

                                            <div class="col-md-6">
                                                <label class="control-label">Status</label>
                                                <select name="status" id="status" class="form-control">
                                                    <option value="">--Select Status--</option>
                                                    <option value="1" <?= ($emp['status'] == '1') ? 'selected' : '' ?>>
                                                        Active</option>
                                                    <option value="0" <?= ($emp['status'] == '0') ? 'selected' : '' ?>>
                                                        Inactive</option>
                                                    <option value="2" <?= ($emp['status'] == '2') ? 'selected' : '' ?>>
                                                        Leave</option>
                                                </select>
                                            </div>

                                            <div class="col-md-6" id="work_type_wrap">
                                                <label class="control-label">Work Type</label>
                                                <select name="work_type" id="work_type" class="form-control">
                                                    <option value="">--Select Work type--</option>
                                                    <?php
                                                    $work_types = [
                                                        'food_delivery' => 'Food Delivery',
                                                        'ridesharing' => 'Ridesharing',
                                                        'others' => 'Others',
                                                    ];
                                                    foreach ($work_types as $value => $label) {
                                                        $selected = (($emp['work_type'] ?? '') === $value) ? 'selected' : '';
                                                        echo '<option value="' . htmlspecialchars($value) . '" ' . $selected . '>' . htmlspecialchars($label) . '</option>';
                                                    }
                                                    ?>
                                                </select>
                                            </div>

                                        </div>

                                        <div class="clear"></div><br>

                                        <div class="col-md-12 text-center">
                                            <button type="submit" name="update_employee" class="btn btn-success">
                                                Update Details
                                            </button>
                                        </div>

                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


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
        function previewImg(e) {
            const img = document.getElementById('preview');
            img.src = URL.createObjectURL(e.target.files[0]);
            img.style.display = 'block';
        }

        (function ($) {
            // Work type stays visible for Leave too (do not clear it)
            function toggleWorkType() {
                $('#work_type_wrap').show();
            }

            function checkPassport() {
                var passport = $.trim($('#passport_no').val());
                var $msg = $('#passport_no_msg');
                var excludeId = $('input[name="id"]').val() || '';

                if (!passport) {
                    $msg.hide().text('');
                    return;
                }

                $.getJSON('ajax/check_passport', {
                    passport_no: passport,
                    exclude_id: excludeId
                }, function (res) {
                    if (res.exists) {
                        $msg.text(res.message || 'Passport number already exists.').show();
                    } else {
                        $msg.hide().text('');
                    }
                });
            }

            $(document).ready(function () {
                toggleWorkType();
                $('#status').on('change', toggleWorkType);
                $('#passport_no').on('blur', checkPassport);
            });
        })(jQuery);
    </script>
</body>

</html>
