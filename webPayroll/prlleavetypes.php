<?php
include('includes/session.inc');
$Title = _('Leave Types Configuration');
include('includes/header.inc');

echo '<link rel="stylesheet" href="' . $RootPath . '/css/smartpayroll.css">';
echo '<style>
/* Leave Types Configuration: full-width administration layout */
.sp-leave-types-page {max-width:1600px;margin:0 auto;padding:8px 18px 30px;}
.sp-leave-types-page .sp-header {display:flex;align-items:center;gap:16px;padding:20px 24px;margin-bottom:20px;border-radius:12px;background:linear-gradient(120deg,#17365d,#245b83);color:#fff;}
.sp-leave-types-page .sp-header-icon {width:54px;height:54px;min-width:54px;border-radius:12px;background:rgba(255,255,255,.14);display:flex;align-items:center;justify-content:center;font-size:25px;}
.sp-leave-types-page .sp-header-title h1 {margin:0;color:#fff;font-size:25px;font-weight:700;}
.sp-leave-types-page .sp-header-title p {margin:5px 0 0;color:rgba(255,255,255,.82);font-size:13px;}
.sp-leave-types-page .sp-content > .sp-row {display:flex;flex-direction:column;gap:20px;margin:0;}
.sp-leave-types-page .sp-col-4,.sp-leave-types-page .sp-col-8 {width:100%;max-width:100%;flex:0 0 100%;padding:0;}
.sp-leave-types-page .sp-card {border:1px solid #dfe5ec;border-radius:11px;box-shadow:0 3px 14px rgba(22,42,66,.06);overflow:hidden;margin:0;}
.sp-leave-types-page .sp-card-header {display:flex;align-items:center;gap:10px;padding:15px 20px;background:#f6f8fb;border-bottom:1px solid #e4e9ef;}
.sp-leave-types-page .sp-card-header h3 {font-size:16px;font-weight:700;margin:0;color:#26384a;}
.sp-leave-types-page .sp-card-body {padding:20px;}
.sp-leave-types-page .sp-card-body.sp-p-0 {padding:0;overflow-x:auto;}
.sp-leave-types-page .sp-form-group {margin-bottom:16px;}
.sp-leave-types-page .sp-label {display:block;font-size:12px;font-weight:700;letter-spacing:.025em;color:#405269;margin-bottom:6px;}
.sp-leave-types-page .sp-input,.sp-leave-types-page .sp-select,.sp-leave-types-page .sp-textarea {width:100%;min-height:40px;border:1px solid #cbd5e1;border-radius:7px;padding:8px 11px;background:#fff;color:#243447;box-shadow:none;}
.sp-leave-types-page .sp-input:focus,.sp-leave-types-page .sp-select:focus,.sp-leave-types-page .sp-textarea:focus {border-color:#3982bd;outline:0;box-shadow:0 0 0 3px rgba(57,130,189,.12);}
.sp-leave-types-page .sp-checkbox {display:flex;align-items:center;gap:8px;padding:9px 11px;border:1px solid #e1e7ee;border-radius:7px;background:#fafbfd;min-height:40px;}
.sp-leave-types-page .sp-checkbox input {margin:0;}
.sp-leave-types-page .sp-table {width:100%;min-width:850px;border-collapse:separate;border-spacing:0;margin:0;}
.sp-leave-types-page .sp-table thead th {position:sticky;top:0;background:#f3f6fa;color:#42546a;font-size:11px;text-transform:uppercase;letter-spacing:.045em;padding:13px 12px;border-bottom:1px solid #dce4ed;white-space:nowrap;}
.sp-leave-types-page .sp-table tbody td {padding:13px 12px;border-bottom:1px solid #edf0f4;vertical-align:middle;}
.sp-leave-types-page .sp-table tbody tr:hover {background:#f8fbff;}
.sp-leave-types-page .sp-table tbody tr:last-child td {border-bottom:0;}
.sp-leave-types-page .sp-table tbody tr {border-left:4px solid transparent;}
.sp-leave-types-page .sp-btn-sm {min-width:34px;min-height:32px;display:inline-flex;align-items:center;justify-content:center;border-radius:6px;margin-right:3px;}
.sp-leave-types-page .sp-leave-action {display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;margin:0 4px 0 0;border:1px solid transparent;border-radius:6px;background:transparent;color:#526477;text-decoration:none;font-size:23px;line-height:1;}
.sp-leave-types-page .sp-leave-action:hover,.sp-leave-types-page .sp-leave-action:focus {color:#173f63;background:#eef3f8;border-color:#d8e1eb;text-decoration:none;outline:0;}
.sp-leave-types-page .sp-leave-action-disabled {color:#a0aab5;cursor:not-allowed;}

.sp-leave-types-page .sp-d-flex {align-items:center;}
.sp-leave-types-page .sp-btn-block {width:auto;min-width:150px;}
@media (max-width:700px) {
 .sp-leave-types-page {padding:5px 8px 20px;}
 .sp-leave-types-page .sp-header {padding:15px;}
 .sp-leave-types-page .sp-header-title h1 {font-size:20px;}
 .sp-leave-types-page .sp-card-body {padding:14px;}
}
</style>';

if(isset($_POST['submit'])) {
    $errors = 0;
    
    if(empty($_POST['leavetype_name'])) {
        prnMsg(_('Leave type name is required'), 'error');
        $errors++;
    }
    if(empty($_POST['leavetype_code'])) {
        prnMsg(_('Leave type code is required'), 'error');
        $errors++;
    }

    if(!isset($_POST['default_quantity']) || (float)$_POST['default_quantity'] < 0) {
        prnMsg(_('Entitlement quantity must be zero or greater'), 'error');
        $errors++;
    }
    if(isset($_POST['entitlement_unit']) && $_POST['entitlement_unit'] != 'WORKING_DAYS'
       && isset($_POST['default_quantity']) && (float)$_POST['default_quantity'] != floor((float)$_POST['default_quantity'])) {
        prnMsg(_('Calendar-day and calendar-month entitlements must be whole numbers'), 'error');
        $errors++;
    }
    if(!isset($_POST['pay_percentage']) || (float)$_POST['pay_percentage'] < 0 || (float)$_POST['pay_percentage'] > 100) {
        prnMsg(_('Pay percentage must be between 0 and 100'), 'error');
        $errors++;
    }
    
    if($errors == 0) {
        if(isset($_POST['leavetype_id'])) {
            $sql = sprintf("UPDATE prlleavetypes SET 
                leavetype_code = '%s',
                leavetype_name = '%s',
                leavetype_name_short = '%s',
                default_days = %d,
                entitlement_unit = '%s',
                default_quantity = %.2f,
                paid_leave = %d,
                pay_percentage = %.2f,
                requires_medical_certificate = %d,
                requires_approval = %d,
                allow_carryover = %d,
                max_carryover_days = %d,
                pro_rata_applicable = %d,
                encashable = %d,
                max_encashment_days = %s,
                requires_handover = %d,
                min_service_months = %d,
                statutory_leave = %d,
                can_be_advanced = %d,
                gender_applicable = '%s',
                color_code = '%s',
                description = '%s',
                sort_order = %d,
                active = %d
                WHERE leavetype_id = %d",
                $_POST['leavetype_code'],
                $_POST['leavetype_name'],
                $_POST['leavetype_name_short'],
                (int)$_POST['default_quantity'],
                $_POST['entitlement_unit'],
                (float)$_POST['default_quantity'],
                isset($_POST['paid_leave']) ? 1 : 0,
                (float)$_POST['pay_percentage'],
                isset($_POST['requires_medical_certificate']) ? 1 : 0,
                isset($_POST['requires_approval']) ? 1 : 0,
                isset($_POST['allow_carryover']) ? 1 : 0,
                (int)$_POST['max_carryover_days'],
                isset($_POST['pro_rata_applicable']) ? 1 : 0,
                isset($_POST['encashable']) ? 1 : 0,
                !empty($_POST['max_encashment_days']) ? (int)$_POST['max_encashment_days'] : 'NULL',
                isset($_POST['requires_handover']) ? 1 : 0,
                (int)$_POST['min_service_months'],
                isset($_POST['statutory_leave']) ? 1 : 0,
                isset($_POST['can_be_advanced']) ? 1 : 0,
                $_POST['gender_applicable'],
                $_POST['color_code'],
                $_POST['description'],
                (int)$_POST['sort_order'],
                isset($_POST['active']) ? 1 : 0,
                (int)$_POST['leavetype_id']
            );
            $msg = _('Leave type updated successfully');
        } else {
            $sql = sprintf("INSERT INTO prlleavetypes 
                (leavetype_code, leavetype_name, leavetype_name_short, default_days, entitlement_unit, default_quantity, paid_leave, pay_percentage,
                requires_medical_certificate, requires_approval, allow_carryover, max_carryover_days,
                pro_rata_applicable, encashable, max_encashment_days, requires_handover, min_service_months,
                statutory_leave, can_be_advanced, gender_applicable, color_code, description, sort_order, active)
                VALUES ( '%s', '%s', '%s', %d, '%s', %.2f, %d, %.2f, %d, %d, %d, %d, %d, %d, %d, %s, %d, %d, %d, %d, '%s', '%s', '%s', %d, %d)",
                $_POST['leavetype_code'],
                $_POST['leavetype_name'],
                $_POST['leavetype_name_short'],
                (int)$_POST['default_quantity'],
                $_POST['entitlement_unit'],
                (float)$_POST['default_quantity'],
                isset($_POST['paid_leave']) ? 1 : 0,
                (float)$_POST['pay_percentage'],
                isset($_POST['requires_medical_certificate']) ? 1 : 0,
                isset($_POST['requires_approval']) ? 1 : 0,
                isset($_POST['allow_carryover']) ? 1 : 0,
                (int)$_POST['max_carryover_days'],
                isset($_POST['pro_rata_applicable']) ? 1 : 0,
                isset($_POST['encashable']) ? 1 : 0,
                !empty($_POST['max_encashment_days']) ? (int)$_POST['max_encashment_days'] : 'NULL',
                isset($_POST['requires_handover']) ? 1 : 0,
                (int)$_POST['min_service_months'],
                isset($_POST['statutory_leave']) ? 1 : 0,
                isset($_POST['can_be_advanced']) ? 1 : 0,
                $_POST['gender_applicable'],
                $_POST['color_code'],
                $_POST['description'],
                (int)$_POST['sort_order'],
                isset($_POST['active']) ? 1 : 0
            );
            $msg = _('Leave type created successfully');
        }
        
        $result = DB_query($sql, $db);
        if($result) {
            prnMsg($msg, 'success');
            unset($_POST);
        }
    }
}

if(isset($_GET['delete'])) {
    $sql = "SELECT COUNT(*) as cnt FROM prlleaveapplications WHERE leavetype_id = " . (int)$_GET['delete'];
    $result = DB_query($sql, $db);
    $row = DB_fetch_array($result);
    
    if($row['cnt'] > 0) {
        prnMsg(_('Cannot delete leave type that has existing applications'), 'warn');
    } else {
        DB_query("DELETE FROM prlleavetypes WHERE leavetype_id = " . (int)$_GET['delete'], $db);
        prnMsg(_('Leave type deleted successfully'), 'success');
    }
}

if(isset($_GET['edit'])) {
    $sql = "SELECT * FROM prlleavetypes WHERE leavetype_id = " . (int)$_GET['edit'];
    $result = DB_query($sql, $db);
    $edit_row = DB_fetch_array($result);
}
?>

<div class="sp-page sp-leave-types-page">
    <div class="sp-header">
        <div class="sp-header-icon">
            <i class="fas fa-calendar-alt"></i>
        </div>
        <div class="sp-header-title">
            <h1><?php echo $Title; ?></h1>
            <p><?php echo _('Configure leave types for Kenyan statutory compliance'); ?></p>
        </div>
    </div>

    <div class="sp-content">
        <div class="sp-row">
            <div class="sp-col-4">
                <div class="sp-card">
                    <div class="sp-card-header">
                        <i class="fas fa-plus-circle"></i>
                        <h3><?php echo isset($edit_row) ? _('Edit Leave Type') : _('Add New Leave Type'); ?></h3>
                    </div>
                    <div class="sp-card-body">
                        <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="FormID" value="<?php echo $_SESSION['FormID']; ?>" />
                            
                            <?php if(isset($edit_row)): ?>
                                <input type="hidden" name="leavetype_id" value="<?php echo $edit_row['leavetype_id']; ?>" />
                            <?php endif; ?>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Leave Code'); ?> *</label>
                                <input type="text" name="leavetype_code" class="sp-input" value="<?php echo isset($edit_row['leavetype_code']) ? htmlspecialchars($edit_row['leavetype_code']) : ''; ?>" required />
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Leave Name'); ?> *</label>
                                <input type="text" name="leavetype_name" class="sp-input" value="<?php echo isset($edit_row['leavetype_name']) ? htmlspecialchars($edit_row['leavetype_name']) : ''; ?>" required />
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Short Name'); ?></label>
                                <input type="text" name="leavetype_name_short" class="sp-input" value="<?php echo isset($edit_row['leavetype_name_short']) ? htmlspecialchars($edit_row['leavetype_name_short']) : ''; ?>" />
                            </div>

                            <div class="sp-row">
                                <div class="sp-col-6">
                                    <div class="sp-form-group">
                                        <label class="sp-label"><?php echo _('Entitlement Amount'); ?></label>
                                        <input type="number" name="default_quantity" class="sp-input" value="<?php echo isset($edit_row['default_quantity']) ? $edit_row['default_quantity'] : (isset($edit_row['default_days']) ? $edit_row['default_days'] : 0); ?>" min="0" step="0.01" required />
                                        <select name="entitlement_unit" class="sp-select">
                                            <?php $unit = isset($edit_row['entitlement_unit']) ? $edit_row['entitlement_unit'] : 'WORKING_DAYS'; ?>
                                            <option value="WORKING_DAYS" <?php echo $unit == 'WORKING_DAYS' ? 'selected' : ''; ?>><?php echo _('Working days'); ?></option>
                                            <option value="CALENDAR_DAYS" <?php echo $unit == 'CALENDAR_DAYS' ? 'selected' : ''; ?>><?php echo _('Calendar days'); ?></option>
                                            <option value="CALENDAR_MONTHS" <?php echo $unit == 'CALENDAR_MONTHS' ? 'selected' : ''; ?>><?php echo _('Calendar months'); ?></option>
                                        </select>
                                    </div>
                                </div>
                                <div class="sp-col-6">
                                    <div class="sp-form-group">
                                        <label class="sp-label"><?php echo _('Color'); ?></label>
                                        <input type="color" name="color_code" class="sp-input" value="<?php echo isset($edit_row['color_code']) ? $edit_row['color_code'] : '#0d6efd'; ?>" style="height:42px;" />
                                    </div>
                                </div>
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Pay Percentage'); ?></label>
                                <input type="number" name="pay_percentage" class="sp-input" value="<?php echo isset($edit_row['pay_percentage']) ? $edit_row['pay_percentage'] : 100; ?>" min="0" max="100" step="0.01" required />
                                <small class="sp-text-muted"><?php echo _('100 = full pay, 50 = half pay, 0 = unpaid leave.'); ?></small>
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Gender Applicable'); ?></label>
                                <select name="gender_applicable" class="sp-select">
                                    <option value="ALL" <?php echo (isset($edit_row['gender_applicable']) && $edit_row['gender_applicable'] == 'ALL') ? 'selected' : ''; ?>><?php echo _('All Employees'); ?></option>
                                    <option value="MALE" <?php echo (isset($edit_row['gender_applicable']) && $edit_row['gender_applicable'] == 'MALE') ? 'selected' : ''; ?>><?php echo _('Male Only'); ?></option>
                                    <option value="FEMALE" <?php echo (isset($edit_row['gender_applicable']) && $edit_row['gender_applicable'] == 'FEMALE') ? 'selected' : ''; ?>><?php echo _('Female Only'); ?></option>
                                </select>
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Options'); ?></label>
                                <div class="sp-row">
                                    <?php
                                    $checkboxes = [
                                        'paid_leave' => _('Paid'),
                                        'requires_medical_certificate' => _('Medical Cert'),
                                        'requires_approval' => _('Approval Req.'),
                                        'allow_carryover' => _('Carry Over'),
                                        'pro_rata_applicable' => _('Pro-Rata'),
                                        'encashable' => _('Encashable'),
                                        'statutory_leave' => _('Statutory'),
                                        'active' => _('Active')
                                    ];
                                    foreach($checkboxes as $name => $label):
                                        $checked = isset($edit_row[$name]) && $edit_row[$name] == 1 ? 'checked' : '';
                                    ?>
                                    <div class="sp-col-6">
                                        <label class="sp-checkbox">
                                            <input type="checkbox" name="<?php echo $name; ?>" value="1" <?php echo $checked; ?> />
                                            <span><?php echo $label; ?></span>
                                        </label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Description'); ?></label>
                                <textarea name="description" class="sp-textarea" rows="3"><?php echo isset($edit_row['description']) ? htmlspecialchars($edit_row['description']) : ''; ?></textarea>
                            </div>

                            <div class="sp-d-flex sp-gap-2">
                                <button type="submit" name="submit" class="sp-btn sp-btn-primary sp-btn-block">
                                    <i class="fas fa-save"></i> <?php echo isset($edit_row) ? _('Update') : _('Save'); ?>
                                </button>
                                <?php if(isset($edit_row)): ?>
                                    <a href="<?php echo $RootPath; ?>/prlleavetypes.php" class="sp-btn sp-btn-secondary">
                                        <i class="fas fa-times"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="sp-col-8">
                <div class="sp-card">
                    <div class="sp-card-header">
                        <i class="fas fa-list"></i>
                        <h3><?php echo _('Configured Leave Types'); ?></h3>
                    </div>
                    <div class="sp-card-body sp-p-0">
                        <table class="sp-table sp-table-color-border">
                            <thead>
                                <tr>
                                    <th><?php echo _('Code'); ?></th>
                                    <th><?php echo _('Leave Type'); ?></th>
                                    <th><?php echo _('Entitlement'); ?></th>
                                    <th><?php echo _('Pay %'); ?></th>
                                    <th><?php echo _('Gender'); ?></th>
                                    <th><?php echo _('Status'); ?></th>
                                    <th><?php echo _('Actions'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT * FROM prlleavetypes ORDER BY sort_order, leavetype_name";
                                $result = DB_query($sql, $db);

                                while($row = DB_fetch_array($result)):
                                    $color = $row['color_code'] ?: '#0d6efd';
                                ?>
                                <tr style="border-left-color: <?php echo $color; ?>;">
                                    <td><strong><?php echo $row['leavetype_code']; ?></strong></td>
                                    <td><?php echo $row['leavetype_name']; ?></td>
                                    <td class="sp-text-center"><?php echo number_format((float)$row['default_quantity'], 2) . ' ' . strtolower(str_replace('_', ' ', $row['entitlement_unit'])); ?></td>
                                    <td class="sp-text-center"><?php echo number_format((float)$row['pay_percentage'], 2); ?>%</td>
                                    <td>
                                        <?php 
                                        $gender_icon = $row['gender_applicable'] == 'FEMALE' ? 'fa-venus' : ($row['gender_applicable'] == 'MALE' ? 'fa-mars' : 'fa-users');
                                        ?>
                                        <i class="fas <?php echo $gender_icon; ?>"></i> <?php echo _($row['gender_applicable']); ?>
                                    </td>
                                    <td>
                                        <?php if($row['active']): ?>
                                            <span class="sp-badge sp-badge-success"><i class="fas fa-check"></i> <?php echo _('Active'); ?></span>
                                        <?php else: ?>
                                            <span class="sp-badge sp-badge-secondary"><i class="fas fa-times"></i> <?php echo _('Inactive'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?php echo $RootPath; ?>/prlleavetypes.php?edit=<?php echo $row['leavetype_id']; ?>"
                                           class="sp-leave-action" title="<?php echo _('Edit leave type'); ?>"
                                           aria-label="<?php echo _('Edit leave type'); ?>">
                                            <span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>
                                        </a>
                                        <?php if(!$row['statutory_leave']): ?>
                                            <a href="<?php echo $RootPath; ?>/prlleavetypes.php?delete=<?php echo $row['leavetype_id']; ?>"
                                               class="sp-leave-action" title="<?php echo _('Delete leave type'); ?>"
                                               aria-label="<?php echo _('Delete leave type'); ?>"
                                               onclick="return confirm('<?php echo _('Are you sure you want to delete this leave type?'); ?>');">
                                                <span class="glyphicon glyphicon-trash" aria-hidden="true"></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="sp-leave-action sp-leave-action-disabled"
                                                  title="<?php echo _('Statutory leave types cannot be deleted'); ?>"
                                                  aria-label="<?php echo _('Statutory leave types cannot be deleted'); ?>">
                                                <span class="glyphicon glyphicon-lock" aria-hidden="true"></span>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('includes/footer.inc'); ?>
