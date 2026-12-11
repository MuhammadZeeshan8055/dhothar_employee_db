<?php

/**
 * Simple leave helpers (beginner friendly).
 *
 * Each leave row has: employee_id, leave_from, leave_to, reason
 * Status in employees table:
 *   1 = Active
 *   2 = Leave
 */

// Create leave table if it does not exist yet
function leave_ensure_table($db)
{
    $sql = "CREATE TABLE IF NOT EXISTS employee_leave (
        id int(11) NOT NULL AUTO_INCREMENT,
        employee_id int(11) NOT NULL,
        leave_from date NOT NULL,
        leave_to date NOT NULL,
        reason varchar(255) DEFAULT NULL,
        created_at datetime DEFAULT NULL,
        updated_at datetime DEFAULT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $db->execute($sql);
}

// Show toast message and go back to leave page
function leave_toast($type, $message)
{
    $_SESSION['toast'] = array(
        'type' => $type,
        'message' => $message
    );
    header('Location: manage_leave');
    exit;
}

// Is this leave happening today?
function leave_is_today($leave_from, $leave_to)
{
    $today = date('Y-m-d');

    if ($leave_from <= $today && $leave_to >= $today) {
        return true;
    }

    return false;
}

// Label for table: On Leave / Upcoming / Completed
function leave_status_text($leave_from, $leave_to)
{
    $today = date('Y-m-d');

    if ($leave_from <= $today && $leave_to >= $today) {
        return 'On Leave';
    }

    if ($leave_from > $today) {
        return 'Upcoming';
    }

    return 'Completed';
}

// CSS class for the status badge
function leave_status_class($status_text)
{
    if ($status_text == 'On Leave') {
        return 'badge-on-leave';
    }

    if ($status_text == 'Upcoming') {
        return 'badge-upcoming';
    }

    return 'badge-completed';
}

// Check if employee has leave covering today
function leave_has_today($db, $employee_id)
{
    leave_ensure_table($db);

    $employee_id = (int) $employee_id;
    $today = $db->escape(date('Y-m-d'));

    $where = "employee_id = $employee_id AND leave_from <= '$today' AND leave_to >= '$today'";
    $count = (int) $db->count('employee_leave', '*', $where);

    if ($count > 0) {
        return true;
    }

    return false;
}

// Update one employee status from leave dates
function leave_update_employee_status($db, $employee_id)
{
    $employee_id = (int) $employee_id;

    if ($employee_id <= 0) {
        return;
    }

    $db->select('add_employee_details', 'id, status', null, "id = $employee_id");
    $rows = $db->getResult();

    if (empty($rows) || !is_array($rows)) {
        return;
    }

    $status = (int) $rows[0]['status'];
    $on_leave = leave_has_today($db, $employee_id);

    // Has leave today -> set Leave
    if ($on_leave == true && $status != 2) {
        $db->update('add_employee_details', array('status' => 2), "id = $employee_id");
        return;
    }

    // No leave today but status is Leave -> set Active
    if ($on_leave == false && $status == 2) {
        $db->update('add_employee_details', array('status' => 1), "id = $employee_id");
    }
}

// Update all employees leave/active status
function leave_update_all_status($db)
{
    leave_ensure_table($db);

    $today = $db->escape(date('Y-m-d'));

    // Set Leave for people with leave today
    $sql1 = "UPDATE add_employee_details e
             INNER JOIN employee_leave l ON l.employee_id = e.id
             SET e.status = 2
             WHERE l.leave_from <= '$today'
               AND l.leave_to >= '$today'
               AND e.status != 2";
    $db->execute($sql1);

    // Set Active when leave is finished
    $sql2 = "UPDATE add_employee_details e
             SET e.status = 1
             WHERE e.status = 2
               AND NOT EXISTS (
                   SELECT 1 FROM employee_leave l
                   WHERE l.employee_id = e.id
                     AND l.leave_from <= '$today'
                     AND l.leave_to >= '$today'
               )";
    $db->execute($sql2);
}

// Get all leave rows with employee name
function leave_get_all($db)
{
    leave_ensure_table($db);

    $join = 'LEFT JOIN add_employee_details ON add_employee_details.id = employee_leave.employee_id';
    $columns = 'employee_leave.*, add_employee_details.name, add_employee_details.company_name, add_employee_details.batch_number';

    $db->select('employee_leave', $columns, $join, null, 'employee_leave.leave_from DESC, employee_leave.id DESC');
    $rows = $db->getResult();

    if (!empty($rows) && is_array($rows)) {
        return $rows;
    }

    return array();
}

// Get leave rows that are active today
function leave_get_today($db)
{
    leave_ensure_table($db);

    $today = $db->escape(date('Y-m-d'));
    $join = 'LEFT JOIN add_employee_details ON add_employee_details.id = employee_leave.employee_id';
    $columns = 'employee_leave.*, add_employee_details.name, add_employee_details.company_name, add_employee_details.batch_number';
    $where = "employee_leave.leave_from <= '$today' AND employee_leave.leave_to >= '$today'";

    $db->select('employee_leave', $columns, $join, $where, 'add_employee_details.name ASC');
    $rows = $db->getResult();

    if (!empty($rows) && is_array($rows)) {
        return $rows;
    }

    return array();
}

// Employee dropdown options (skip inactive)
function leave_employee_options($db)
{
    $db->select('add_employee_details', 'id, name, company_name, status', null, 'status != 0', 'name ASC');
    $rows = $db->getResult();

    if (empty($rows) || !is_array($rows)) {
        return '';
    }

    $html = '';

    foreach ($rows as $emp) {
        $id = $emp['id'];
        $label = $emp['name'];

        if (!empty($emp['company_name'])) {
            $label .= ' - ' . $emp['company_name'];
        }

        if ((int) $emp['status'] == 2) {
            $label .= ' (On Leave)';
        }

        $html .= '<option value="' . htmlspecialchars($id) . '">' . htmlspecialchars($label) . '</option>';
    }

    return $html;
}
