<?php
include('includes/session.inc');
$Title = _('Maintain Employee Records');
include('includes/header.inc');
include('ExtFunc/Payrollfunctions.php');
include('ExtFunc/humanresource.inc');
include('ExtFunc/employeetypes.inc');
include('ExtFunc/salary.inc');
include('includes/encrypt.inc');
require_once('Mailer/CustomMailerclass.php');

echo '<link rel="stylesheet" href="' . $RootPath . '/css/smartpayroll.css">';

$departments = GetDepartments();
$positions = GetPositions();
$banks = GetBanks();
$establishments = GetEstablishments();

/*
 * The employee form is also used for a new, empty record. Initialise optional
 * controls before any save/update handler reads them, and again after
 * cleardata()/showemployee() before rendering.
 */
$employeeFormFields = array(
    'pfno', 'status', 'fname', 'mname', 'lname', 'idno', 'pinno',
    'nssfno', 'nhifno', 'telno', 'email', 'noofhrsperday', 'freqcode',
    'branch', 'bankaccount', 'bank', 'bankbranch', 'position',
    'department', 'dob', 'doe', 'dot',
    'property1', 'property2', 'property3', 'property4', 'property5',
    'property6', 'property7', 'property8', 'property9', 'property10'
);
foreach ($employeeFormFields as $fieldName) {
    if (!isset($_POST[$fieldName])) {
        $_POST[$fieldName] = '';
    }
}

if(isset($_GET['pfno'])){ 
    cleardata();
    $_POST['pfno'] = $_GET['pfno']; 
    $PFNO = $_GET['pfno']; 
}

if(isset($_GET['editid'])){  
    cleardata();
    $_POST['pfno'] = $_GET['editid'];
    $PFNO = $_GET['editid'];
}

if(isset($_POST['editpfno'])){  
    $_POST['pfno'] = $_POST['editpfno'];
    $PFNO = $_POST['editpfno'];
}

/* Revoke the employee's current passwordless leave application link. */
if(isset($_POST['revoke_leave_portal_link'])) {
    $linkPfno = isset($_POST['editpfno']) ? trim($_POST['editpfno']) : '';
    if($linkPfno === '') {
        prnMsg(_('Open an employee record before revoking its leave application link.'), 'error');
    } else {
        $safePfno = DB_escape_string($linkPfno);
        $revokeResult = DB_query(
            "UPDATE prlemployeeleavelinks SET revoked_at = NOW()
             WHERE pf_no = '$safePfno' AND revoked_at IS NULL",
            $db,
            '',
            '',
            false,
            false
        );
        if(!$revokeResult) {
            prnMsg(_('The leave-link table is not available. Run SQL/employee_leave_link_tokens.sql in this company payroll database.'), 'error');
        } elseif(DB_affected_rows($revokeResult) > 0) {
            prnMsg(_('The employee leave application link has been revoked. Any previously issued copy will no longer work.'), 'success');
        } else {
            prnMsg(_('There was no active employee leave link to revoke.'), 'info');
        }
    }
}

/* Generate a new reusable link. Issuing a new link automatically invalidates the previous one. */
if(isset($_POST['send_leave_portal_link'])) {
    $linkPfno = isset($_POST['editpfno']) ? trim($_POST['editpfno']) : '';
    if($linkPfno === '') {
        prnMsg(_('Save or open an employee record before sending the leave application link.'), 'error');
    } else {
        $safePfno = DB_escape_string($linkPfno);
        $employeeResult = DB_query(
            "SELECT pf_no, fname, mname, lname, email
             FROM prlemployeemaster
             WHERE pf_no = '$safePfno'
               AND COALESCE(Inactive, 0) = 0
               AND (dateterminated IS NULL OR dateterminated = '0000-00-00' OR dateterminated >= CURDATE())
             LIMIT 1",
            $db
        );
        $linkEmployee = DB_fetch_array($employeeResult);

        if(!$linkEmployee) {
            prnMsg(_('The employee record could not be found or the employee is inactive/terminated.'), 'error');
        } elseif(trim($linkEmployee['email']) === '' || !filter_var(trim($linkEmployee['email']), FILTER_VALIDATE_EMAIL)) {
            prnMsg(_('Enter a valid email address in this employee record before sending the leave application link.'), 'error');
        } else {
            $employeePfno = trim($linkEmployee['pf_no']);
            $companyDatabase = isset($_SESSION['DatabaseName']) ? trim((string)$_SESSION['DatabaseName']) : '';
            if($companyDatabase === '') {
                prnMsg(_('The current payroll company could not be identified.'), 'error');
            } else {
                try {
                    $token = bin2hex(random_bytes(32));
                } catch (Exception $tokenError) {
                    $token = '';
                }

                if($token === '') {
                    prnMsg(_('A secure leave-link token could not be generated. Please try again.'), 'error');
                } else {
                    $tokenHash = hash('sha256', $token);
                    $issuedBy = isset($_SESSION['UserID']) ? trim((string)$_SESSION['UserID']) : '';
                    $safeTokenHash = DB_escape_string($tokenHash);
                    $safeIssuedBy = DB_escape_string($issuedBy);
                    $saveTokenSql = "INSERT INTO prlemployeeleavelinks
                        (pf_no, token_hash, issued_at, issued_by, revoked_at)
                        VALUES ('$safePfno', '$safeTokenHash', NOW(), '$safeIssuedBy', NULL)
                        ON DUPLICATE KEY UPDATE
                            token_hash = VALUES(token_hash),
                            issued_at = VALUES(issued_at),
                            issued_by = VALUES(issued_by),
                            revoked_at = NULL";

                    DB_Txn_Begin($db);
                    $savedToken = DB_query($saveTokenSql, $db, '', '', false, false);
                    if(!$savedToken) {
                        DB_Txn_Rollback($db);
                        DB_query('SET autocommit=1', $db);
                        prnMsg(_('The leave-link table is not installed. Run SQL/employee_leave_link_tokens.sql in this company payroll database.'), 'error');
                    } else {
                        $portalUrl = 'https://payroll.erplabworks.co.ke/prlleaveapplication.php?company=' .
                            rawurlencode($companyDatabase) . '&emp=' . rawurlencode($employeePfno) .
                            '&token=' . rawurlencode($token);
                        $recipientName = trim($linkEmployee['fname'] . ' ' . $linkEmployee['mname'] . ' ' . $linkEmployee['lname']);
                        $safeName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
                        $safeId = htmlspecialchars($employeePfno, ENT_QUOTES, 'UTF-8');
                        $safeUrl = htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8');
                        $subject = _('Your Employee Leave Application Link');
                        $body = '<p>Dear ' . $safeName . ',</p>' .
                            '<p>Use the personal link below whenever you need to apply for leave:</p>' .
                            '<p><a href="' . $safeUrl . '">Open Leave Application</a></p>' .
                            '<p><strong>Payroll ID:</strong> ' . $safeId . '</p>' .
                            '<p>No payroll username or password is required. This link does not expire and can be reused from your phone or another device.</p>' .
                            '<p>Please keep the link private. If it is lost or shared, contact HR so it can be replaced or revoked.</p>';

                        $mailer = new MyMailer();
                        if($mailer->sendmail(trim($linkEmployee['email']), $subject, $body)) {
                            DB_Txn_Commit($db);
                            prnMsg(_('A reusable leave application link has been sent to ') . htmlspecialchars($linkEmployee['email'], ENT_QUOTES, 'UTF-8') . '.', 'success');
                        } else {
                            DB_Txn_Rollback($db);
                            DB_query('SET autocommit=1', $db);
                            prnMsg(_('Unable to send the leave application link. The previous link remains unchanged. SMTP error: ') . htmlspecialchars($mailer->lastError, ENT_QUOTES, 'UTF-8'), 'error');
                        }
                    }
                }
            }
        }
    }
}

if(isset($_POST['saverecord']) || isset($_POST['submitrecord'])){
    $errors = 0;
    
    if(mb_strlen($_POST['pfno']) == 0){ prnMsg(_('Please click to get Payroll No'), 'warn'); $errors = 1;}
    if(mb_strlen($_POST['fname']) == 0){ prnMsg(_('Please enter the First Name'), 'warn'); $errors = 1;}
    if(mb_strlen($_POST['idno']) == 0){ prnMsg(_('Please enter the ID'), 'warn'); $errors = 1;}
    if(mb_strlen($_POST['telno']) == 0){ prnMsg(_('Please enter the Telephone No'), 'warn'); $errors = 1;}
    if(isset($_POST['saverecord']) && !filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL)){ prnMsg(_('Enter a valid employee email address before sending the employee leave application link.'), 'warn'); $errors = 1;}
    if(mb_strlen($_POST['dob']) == 0){ prnMsg(_('Please enter the Date of Birth'), 'warn'); $errors = 1;}
    if(mb_strlen($_POST['doe']) == 0){ prnMsg(_('Please enter the Date Employed'), 'warn'); $errors = 1;}
    if($_POST['freqcode'] == '2' || $_POST['freqcode'] == '3'){ 
        if(!mb_strlen($_POST['dot']) > 0){ prnMsg(_('Please enter the date the contract ends'), 'warn'); $errors = 1;}
    }
    
    if($errors == 1){
        unset($_POST['saverecord']);
        unset($_POST['submitrecord']);
    }
    
    if(isset($_POST['saverecord'])) {
        if (savemployee()) {
            cleardata();
        }
    }

    if(isset($_POST['submitrecord'])) {
        if (editemployee()) {
            cleardata();
        }
    }
}

if(isset($_POST['pfno']) and !isset($_POST['editpfno'])){
    showemployee(); 
}

foreach ($employeeFormFields as $fieldName) {
    if (!isset($_POST[$fieldName])) {
        $_POST[$fieldName] = '';
    }
}

$self = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');
?>

<div class="sp-page">
    <div class="sp-header">
        <div class="sp-header-icon">
            <i class="fas fa-user-plus"></i>
        </div>
        <div class="sp-header-title">
            <h1><?php echo $Title; ?></h1>
            <p><?php echo _('Add or edit employee master records'); ?></p>
        </div>
    </div>

    <div class="sp-content">
        <form method="post" action="<?php echo $self; ?>" id="prlhrform">
            <input type="hidden" name="FormID" value="<?php echo $_SESSION['FormID']; ?>" />

            <?php if(isset($PFNO)): ?>
                <input type="hidden" name="editpfno" value="<?php echo $PFNO; ?>"/>
            <?php endif; ?>

            <div class="sp-card">
                <div class="sp-card-header">
                    <i class="fas fa-user"></i>
                    <h3><?php echo _('Employment Details'); ?></h3>
                </div>
                <div class="sp-card-body">
                    <div class="sp-row">
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Employment Type'); ?></label>
                                <select name="freqcode" class="sp-select" id="PrType" onchange="this.form.submit();">
                                    <?php foreach($employment as $key => $value): ?>
                                        <option value="<?php echo $key; ?>" <?php echo ($key == trim($_POST['freqcode'])) ? 'selected' : ''; ?>>
                                            <?php echo $value; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Branch'); ?></label>
                                <select name="branch" class="sp-select">
                                    <option value="">-- <?php echo _('Select'); ?> --</option>
                                    <?php
                                    $SQL = "SELECT * FROM prlestablishment";
                                    $ResultIndex = DB_query($SQL, $db);
                                    while($row = DB_fetch_array($ResultIndex)):
                                    ?>
                                        <option value="<?php echo $row['code']; ?>" <?php echo ($row['code'] == $_POST['branch']) ? 'selected' : ''; ?>>
                                            <?php echo trim($row['name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Department'); ?></label>
                                <select name="department" class="sp-select">
                                    <option value="">-- <?php echo _('Select'); ?> --</option>
                                    <?php foreach($departments as $row): ?>
                                        <option value="<?php echo trim($row['code']); ?>" <?php echo ($row['code'] == trim($_POST['department'])) ? 'selected' : ''; ?>>
                                            <?php echo trim($row['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Position'); ?></label>
                                <select name="position" class="sp-select">
                                    <option value="">-- <?php echo _('Select'); ?> --</option>
                                    <?php foreach($positions as $row): ?>
                                        <option value="<?php echo trim($row['code']); ?>" <?php echo ($row['code'] == trim($_POST['position'])) ? 'selected' : ''; ?>>
                                            <?php echo trim($row['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sp-card" style="margin-top: var(--sp-spacing-md);">
                <div class="sp-card-header">
                    <i class="fas fa-id-card"></i>
                    <h3><?php echo _('Personal Information'); ?></h3>
                </div>
                <div class="sp-card-body">
                    <div class="sp-row">
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo isset($PFNO) ? _('PayRoll ID') : ''; ?></label>
                                <?php if(!isset($PFNO)): ?>
                                    <input type="button" name="GetPrNo" id="GetPrNo" class="sp-btn sp-btn-secondary" value="<?php echo _('Get PayRoll ID'); ?>"/>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('PayRoll No'); ?></label>
                                <input type="text" name="pfno" id="pfidno" class="sp-input" value="<?php echo $_POST['pfno']; ?>" readonly />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('ID No.'); ?></label>
                                <input type="text" name="idno" class="sp-input" value="<?php echo $_POST['idno']; ?>" maxlength="20" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Salutation'); ?></label>
                                <select name="status" class="sp-select">
                                    <option value="Mr" <?php echo ($_POST['status'] == 'Mr') ? 'selected' : ''; ?>><?php echo _('Mr'); ?></option>
                                    <option value="Mrs" <?php echo ($_POST['status'] == 'Mrs') ? 'selected' : ''; ?>><?php echo _('Mrs'); ?></option>
                                    <option value="Ms" <?php echo ($_POST['status'] == 'Ms') ? 'selected' : ''; ?>><?php echo _('Ms'); ?></option>
                                    <option value="Dr" <?php echo ($_POST['status'] == 'Dr') ? 'selected' : ''; ?>><?php echo _('Dr'); ?></option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="sp-row">
                        <div class="sp-col-4">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('First Name'); ?> *</label>
                                <input type="text" name="fname" class="sp-input" value="<?php echo $_POST['fname']; ?>" required />
                            </div>
                        </div>
                        <div class="sp-col-4">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Middle Name'); ?></label>
                                <input type="text" name="mname" class="sp-input" value="<?php echo $_POST['mname']; ?>" />
                            </div>
                        </div>
                        <div class="sp-col-4">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Last Name'); ?></label>
                                <input type="text" name="lname" class="sp-input" value="<?php echo $_POST['lname']; ?>" />
                            </div>
                        </div>
                    </div>

                    <div class="sp-row">
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Date of Birth'); ?></label>
                                <input type="date" name="dob" class="sp-input" value="<?php echo htmlspecialchars($_POST['dob'], ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Date Employed'); ?></label>
                                <input type="date" name="doe" class="sp-input" value="<?php echo htmlspecialchars($_POST['doe'], ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Contract End Date'); ?></label>
                                <input type="date" name="dot" class="sp-input" value="<?php echo htmlspecialchars($_POST['dot'], ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Work Hours/Day'); ?></label>
                                <input type="number" name="noofhrsperday" class="sp-input" value="<?php echo $_POST['noofhrsperday'] ?: 8; ?>" min="1" max="24" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sp-card" style="margin-top: var(--sp-spacing-md);">
                <div class="sp-card-header">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <h3><?php echo _('Tax & Banking Information'); ?></h3>
                </div>
                <div class="sp-card-body">
                    <div class="sp-row">
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('P.I.N.'); ?></label>
                                <input type="text" name="pinno" class="sp-input" value="<?php echo $_POST['pinno']; ?>" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('N.S.S.F. No.'); ?></label>
                                <input type="text" name="nssfno" class="sp-input" value="<?php echo $_POST['nssfno']; ?>" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('N.H.I.F. No.'); ?></label>
                                <input type="text" name="nhifno" class="sp-input" value="<?php echo $_POST['nhifno']; ?>" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Telephone No.'); ?></label>
                                <input type="text" name="telno" class="sp-input" value="<?php echo $_POST['telno']; ?>" />
                            </div>
                        </div>
                    </div>

                    <div class="sp-row">
                        <div class="sp-col-6">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Email Address'); ?></label>
                                <input type="email" name="email" class="sp-input" value="<?php echo $_POST['email']; ?>" <?php echo !isset($PFNO) ? 'required' : ''; ?> />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Bank Account No.'); ?></label>
                                <input type="text" name="bankaccount" class="sp-input" value="<?php echo $_POST['bankaccount']; ?>" />
                            </div>
                        </div>
                        <div class="sp-col-3">
                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Bank'); ?></label>
                                <select name="bank" class="sp-select">
                                    <option value="">-- <?php echo _('Select'); ?> --</option>
                                    <?php foreach($banks as $row): ?>
                                        <option value="<?php echo $row['code']; ?>" <?php echo ($row['code'] == $_POST['bank']) ? 'selected' : ''; ?>>
                                            <?php echo $row['bankname']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php echo createcustom(); ?>

            <div class="sp-d-flex sp-justify-between sp-mt-3">
                <div>
                    <button type="submit" class="sp-btn sp-btn-secondary">
                        <i class="fas fa-sync-alt"></i> <?php echo _('Refresh'); ?>
                    </button>
                </div>
                <div class="sp-d-flex sp-gap-2">
                    <?php if(!isset($PFNO)): ?>
                        <button type="submit" name="saverecord" class="sp-btn sp-btn-success">
                            <i class="fas fa-user-plus"></i> <?php echo _('Create Employee'); ?>
                        </button>
                    <?php else: ?>
                        <button type="submit" name="submitrecord" class="sp-btn sp-btn-primary">
                            <i class="fas fa-save"></i> <?php echo _('Update Employee'); ?>
                        </button>
                        <button type="submit" name="send_leave_portal_link" value="1" class="sp-btn sp-btn-secondary" formnovalidate>
                            <i class="fas fa-envelope"></i> <?php echo _('Send / Replace Leave Link'); ?>
                        </button>
                        <button type="submit" name="revoke_leave_portal_link" value="1" class="sp-btn sp-btn-danger" formnovalidate onclick="return confirm('<?php echo _('Revoke the employee leave application link? Existing copies will stop working.'); ?>');">
                            <i class="fas fa-ban"></i> <?php echo _('Revoke Leave Link'); ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include('includes/footer.inc'); ?>
