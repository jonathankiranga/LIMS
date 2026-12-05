<?php
include('includes/session.inc');
include('includes/CurrenciesArray.php');
// To get the currency name from the currency code.
include('includes/CountriesArray.php');
$Title = _('Financial Periods');
include('includes/header.inc');
include('includes/SQL_CommonFunctions.inc');
include('includes/chartbalancing.inc');
include('includes/AccountBalance.inc');

$REsults = DB_query('Select periodno from `financialperiods` B where COALESCE(B.closed,0)=0 Group by periodno',$db);
$financialperiods = DB_fetch_row($REsults);
$YearPeriod = is_null($financialperiods[0]) ? 0 : (int)$financialperiods[0];

if (is_null($financialperiods[0])) {
    $existingPeriodsResult = DB_query("SELECT COUNT(*) AS period_count FROM financialperiods", $db);
    $existingPeriodsRow = $existingPeriodsResult ? DB_fetch_array($existingPeriodsResult) : false;

    // Only initialise a financial year for a new database. When all existing
    // months are closed, leave the year-end close action in control of creating
    // the next year; otherwise page loading would pre-create duplicate months.
    if ($existingPeriodsRow && (int)$existingPeriodsRow['period_count'] === 0) {
        CreateNewFinancialPeriod();
        $REsults = DB_query('SELECT periodno FROM `financialperiods` WHERE COALESCE(closed,0)=0 GROUP BY periodno', $db);
        $financialperiods = DB_fetch_row($REsults);
        $YearPeriod = is_null($financialperiods[0]) ? 0 : (int)$financialperiods[0];
    }
}

if ($YearPeriod > 0) {
    DB_Profit_loss();
}
     
$_SESSION['p&lbalancecfwdclosing'] = 0;
 


$yearEndReconciliation = false;
$yearEndReconciliationError = '';
if (isset($_POST['ReconcileYear'])) {
    if (!Is_date(isset($_POST['FinancialYearBegins']) ? $_POST['FinancialYearBegins'] : '')) {
        $yearEndReconciliationError = 'Enter a valid next financial year start date.';
    } else {
        $nextStart = FormatDateForSQL($_POST['FinancialYearBegins']);
        $yearStart = date('Y-m-d', strtotime($nextStart . ' -12 months'));
        $yearEnd = date('Y-m-d', strtotime($nextStart . ' -1 day'));
        $startSql = mysqli_real_escape_string($db, $yearStart);
        $endSql = mysqli_real_escape_string($db, $yearEnd);
        $periodResult = DB_query("SELECT periodno FROM financialperiods GROUP BY periodno
                                  HAVING MIN(start_date) = '$startSql' AND MAX(end_date) = '$endSql' AND COUNT(*) = 12 LIMIT 1", $db);
        $periodRow = $periodResult ? DB_fetch_array($periodResult) : false;
        if (!$periodRow) {
            $yearEndReconciliationError = 'No complete 12-month financial year matches the selected next-year start date.';
        } else {
            $yearEndReconciliation = DB_YearEndReconciliation((int)$periodRow['periodno'], $yearEndReconciliationError);
            if ($yearEndReconciliation) {
                $auditText = mysqli_real_escape_string($db, 'Year-end reconciliation run for period ' . (int)$periodRow['periodno'] .
                    ': Trading Account ' . number_format($yearEndReconciliation['trading_profit'], 2, '.', '') .
                    ', nominal ledger ' . number_format($yearEndReconciliation['nominal_profit'], 2, '.', '') .
                    ', variance ' . number_format($yearEndReconciliation['variance'], 2, '.', ''));
                $auditUser = mysqli_real_escape_string($db, isset($_SESSION['UserID']) ? $_SESSION['UserID'] : '');
                DB_query("INSERT INTO audittrail (transactiondate, userid, querystring) VALUES (NOW(), '$auditUser', '$auditText')", $db);
            }
        }
    }
}

if (isset($_POST['submit'])) {
    if (!Is_date(isset($_POST['FinancialYearBegins']) ? $_POST['FinancialYearBegins'] : '')) {
        prnMsg('Enter a valid start date for the new financial year.', 'error');
    } else {
        $nextYearStart = FormatDateForSQL($_POST['FinancialYearBegins']);
        $yearEnd = date('Y-m-d', strtotime($nextYearStart . ' -1 day'));
        if ($yearEnd > date('Y-m-d')) {
            prnMsg('Year-end close is not permitted before the final day of the financial year (' . ConvertSQLDate($yearEnd) . ').', 'warn');
        } else {
        $yearStart = date('Y-m-d', strtotime($nextYearStart . ' -12 months'));
        $escapedYearEnd = mysqli_real_escape_string($db, $yearEnd);
        $escapedYearStart = mysqli_real_escape_string($db, $yearStart);

        $yearResult = DB_query("SELECT periodno, MIN(start_date) AS year_start,
                                       MAX(end_date) AS year_end,
                                       COUNT(*) AS month_count,
                                       SUM(CASE WHEN COALESCE(closed, 0) = 1 THEN 1 ELSE 0 END) AS closed_count
                                FROM financialperiods
                                GROUP BY periodno
                                HAVING COUNT(*) = 12
                                   AND SUM(CASE WHEN COALESCE(closed, 0) = 1 THEN 1 ELSE 0 END) = 12
                                   AND MIN(start_date) = '$escapedYearStart'
                                   AND MAX(end_date) = '$escapedYearEnd'
                                ORDER BY MAX(end_date) DESC
                                LIMIT 1", $db);
        $closingYear = $yearResult ? DB_fetch_array($yearResult) : false;

        if (!$closingYear) {
            prnMsg('Year-end close blocked. The financial year immediately before the new start date must contain all 12 months, and every month must already be closed.', 'warn');
        } else {
            $yearPeriod = (int)$closingYear['periodno'];
            $closeMarker = 'YEAR-END CLOSE periodno=' . $yearPeriod;
            $escapedMarker = mysqli_real_escape_string($db, $closeMarker);

            // Lock all 12 month rows before checking the close marker. This
            // serialises simultaneous close requests for the same year.
            DB_Txn_Begin($db);
            $lockedMonths = DB_query("SELECT start_date, end_date, closed
                                      FROM financialperiods
                                      WHERE periodno = " . $yearPeriod . "
                                      ORDER BY start_date
                                      FOR UPDATE", $db);

            $monthsValid = $lockedMonths && DB_num_rows($lockedMonths) === 12 && DB_error_no($db) === 0;
            $expectedMonthStart = $yearStart;
            if ($monthsValid) {
                while ($monthRow = DB_fetch_array($lockedMonths)) {
                    if ((int)$monthRow['closed'] !== 1 || $monthRow['start_date'] !== $expectedMonthStart) {
                        $monthsValid = false;
                        break;
                    }
                    $expectedMonthStart = date('Y-m-d', strtotime($monthRow['end_date'] . ' +1 day'));
                }
                if ($expectedMonthStart !== $nextYearStart) {
                    $monthsValid = false;
                }
            }

            if (!$monthsValid) {
                DB_Txn_Rollback($db);
                prnMsg('Year-end close blocked. The 12 financial month records must be consecutive, complete and closed.', 'error');
            } else {
                $alreadyClosed = DB_query("SELECT transactiondate FROM audittrail
                                           WHERE querystring = '$escapedMarker'
                                           LIMIT 1", $db);
                if ($alreadyClosed && DB_num_rows($alreadyClosed) > 0) {
                    DB_Txn_Rollback($db);
                    prnMsg('This financial year already has a recorded year-end close. Duplicate closing journals are not permitted.', 'error');
                } else {
                    $openEarlier = DB_query("SELECT COUNT(*) AS open_count
                                             FROM financialperiods
                                             WHERE end_date <= '$escapedYearEnd'
                                               AND COALESCE(closed, 0) = 0", $db);
                    $openRow = $openEarlier ? DB_fetch_array($openEarlier) : false;

                    if (!$openRow || (int)$openRow['open_count'] > 0) {
                        DB_Txn_Rollback($db);
                        prnMsg('Year-end close blocked. There are still open financial months on or before the year-end date.', 'warn');
                    } else {
                        $closeError = '';
                        $closingData = DB_BuildYearEndClosingEntries($yearPeriod, $closeError);

                        if ($closingData === false) {
                            DB_Txn_Rollback($db);
                            prnMsg($closeError, 'error');
                        } else {
                            $currencyResult = DB_query("SELECT currabrev FROM currencies WHERE rate = 1 ORDER BY currabrev LIMIT 1", $db);
                            $currencyRow = $currencyResult ? DB_fetch_row($currencyResult) : false;

                            if (!$currencyRow || empty($currencyRow[0])) {
                                DB_Txn_Rollback($db);
                                prnMsg('Year-end close blocked. The functional currency could not be identified.', 'error');
                            } else {
                                // Post the closing journal on the first day of the new
                                // financial year. This preserves the completed year's P&L
                                // report while carrying the result into opening Retained Earnings.
                                $nextYearEnd = date('Y-m-d', strtotime($nextYearStart . ' +12 months -1 day'));
                                $followingYearStart = date('Y-m-d', strtotime($nextYearStart . ' +12 months'));
                                $escapedNextYearStart = mysqli_real_escape_string($db, $nextYearStart);
                                $escapedFollowingYearStart = mysqli_real_escape_string($db, $followingYearStart);
                                $escapedNextYearEnd = mysqli_real_escape_string($db, $nextYearEnd);

                                // Older versions could pre-create the next year's
                                // months when this page was opened. Reuse a complete
                                // open year if it already exists; never close it and
                                // insert duplicate month rows.
                                $futureYearResult = DB_query("SELECT periodno,
                                                                     MIN(start_date) AS year_start,
                                                                     MAX(end_date) AS year_end,
                                                                     COUNT(*) AS month_count,
                                                                     SUM(CASE WHEN COALESCE(closed, 0) = 0 THEN 1 ELSE 0 END) AS open_count
                                                              FROM financialperiods
                                                              WHERE start_date >= '$escapedNextYearStart'
                                                                AND start_date < DATE_ADD('$escapedNextYearStart', INTERVAL 12 MONTH)
                                                              GROUP BY periodno
                                                              ORDER BY MIN(start_date)", $db);
                                $futureYearRows = $futureYearResult ? DB_num_rows($futureYearResult) : 0;
                                $periodSetupFailed = false;
                                $periodSetupMessage = '';

                                if ($futureYearRows > 0) {
                                    $futureYear = $futureYearRows === 1 ? DB_fetch_array($futureYearResult) : false;
                                    if (!$futureYear ||
                                        (int)$futureYear['month_count'] !== 12 ||
                                        (int)$futureYear['open_count'] !== 12 ||
                                        $futureYear['year_start'] !== $nextYearStart ||
                                        $futureYear['year_end'] !== $nextYearEnd) {
                                        $periodSetupFailed = true;
                                        $periodSetupMessage = 'The next financial year already has an incomplete, closed or inconsistent set of months. Resolve those period records before closing this year.';
                                    } else {
                                        DB_query("UPDATE config
                                                  SET confvalue = '$escapedFollowingYearStart'
                                                  WHERE confname = 'FinancialYearBegins'", $db);
                                    }
                                } else {
                                    DB_query("UPDATE config
                                              SET confvalue = '$escapedNextYearStart'
                                              WHERE confname = 'FinancialYearBegins'", $db);
                                    if (DB_error_no($db) === 0) {
                                        RollOverfinancialperiods();
                                        CreateNewFinancialPeriod();
                                    }
                                }

                                if (!$periodSetupFailed && DB_error_no($db) === 0) {
                                    DB_query("UPDATE companies
                                              SET PeriodRollover = CASE
                                                  WHEN PeriodRollover IS NULL OR PeriodRollover < '$escapedYearEnd'
                                                  THEN '$escapedYearEnd'
                                                  ELSE PeriodRollover
                                              END
                                              WHERE coycode = 1", $db);
                                }

                                $postingFailed = $periodSetupFailed || DB_error_no($db) > 0;
                                if (!$postingFailed) {
                                    $_POST['ClosingDate'] = ConvertSQLDate($nextYearStart);
                                    $_POST['JournalNo'] = GetNextTransNo(3, $db);
                                    $_POST['currency'] = $currencyRow[0];
                                    $_POST['DimensionOne'] = '';
                                    $_POST['DimensionTwo'] = '';
                                    $_POST['comments'] = $closeMarker;
                                    $_POST['Financial_Periods'] = $yearPeriod;
                                    $_SESSION['JournalEntryDetails'] = $closingData['entries'];
                                    $_SESSION['JournalEntryIndexNo'] = count($closingData['entries']) - 1;

                                    if (count($closingData['entries']) > 0) {
                                        $journal = new journalentries();
                                        $journalSql = $journal->SaveJournal();
                                        foreach ($journalSql as $sql) {
                                            $saveResult = DB_query($sql, $db);
                                            if ($saveResult === false || DB_error_no($db) > 0) {
                                                $postingFailed = true;
                                                break;
                                            }
                                        }
                                    }
                                }

                                if (!$postingFailed && DB_error_no($db) === 0) {
                                    $auditUser = mysqli_real_escape_string($db, isset($_SESSION['UserID']) ? $_SESSION['UserID'] : '');
                                    DB_query("INSERT INTO audittrail (transactiondate, userid, querystring)
                                              VALUES (NOW(), '$auditUser', '$escapedMarker')", $db);
                                }
                                if ($postingFailed || DB_error_no($db) > 0) {
                                    DB_Txn_Rollback($db);
                                    prnMsg('The year-end close was rolled back. ' . $periodSetupMessage . ' No closing journal or new financial year changes were committed. ' . DB_error_msg($db), 'error');
                                } else {
                                    DB_Txn_Commit($db);
                                    prnMsg('Financial year closed. ' . count($closingData['entries']) . ' nominal ledger balances were transferred to Retained Earnings. Verified annual result: ' . number_format($closingData['profit'], 2) . ' ' . htmlspecialchars($currencyRow[0], ENT_QUOTES, 'UTF-8') . '.', 'success');
                                }
                            }
                        }
                    }
                }
            }
        }
        }
    }
}

if (isset($_POST['CloseMonth'])) {
    DB_Txn_Begin($db);

    $openPeriodResult = DB_query("SELECT start_date, end_date, periodno, Name
                                  FROM `financialperiods`
                                  WHERE COALESCE(closed, 0) = 0
                                  ORDER BY start_date ASC
                                  LIMIT 1
                                  FOR UPDATE", $db);
    $openPeriod = $openPeriodResult ? DB_fetch_array($openPeriodResult) : false;

    if (!$openPeriod) {
        DB_Txn_Rollback($db);
        prnMsg('There are no open financial months to close.', 'info');
    } elseif ($openPeriod['end_date'] > date('Y-m-d')) {
        DB_Txn_Rollback($db);
        prnMsg('This financial month cannot be closed before its end date (' . ConvertSQLDate($openPeriod['end_date']) . ').', 'warn');
    } else {
        $periodStart = mysqli_real_escape_string($db, $openPeriod['start_date']);
        $periodEnd = mysqli_real_escape_string($db, $openPeriod['end_date']);
        $closeResult = DB_query("UPDATE `financialperiods`
                                 SET closed = 1
                                 WHERE start_date = '$periodStart'
                                   AND COALESCE(closed, 0) = 0", $db);

        if (!$closeResult || DB_error_no($db) > 0 || mysqli_affected_rows($db) !== 1) {
            DB_Txn_Rollback($db);
            prnMsg('The month was not closed. No period changes were committed.', 'error');
        } else {
            DB_query("UPDATE companies
                      SET PeriodRollover = CASE
                          WHEN PeriodRollover IS NULL OR PeriodRollover < '$periodEnd' THEN '$periodEnd'
                          ELSE PeriodRollover
                      END
                      WHERE coycode = 1", $db);

            $auditUser = mysqli_real_escape_string($db, isset($_SESSION['UserID']) ? $_SESSION['UserID'] : '');
            $auditText = mysqli_real_escape_string($db, 'Closed financial month ' . $openPeriod['Name'] . ' (' . $periodStart . ' to ' . $periodEnd . '), financial period group ' . (int)$openPeriod['periodno']);
            DB_query("INSERT INTO audittrail (transactiondate, userid, querystring)
                      VALUES (NOW(), '$auditUser', '$auditText')", $db);

            if (DB_error_no($db) > 0) {
                DB_Txn_Rollback($db);
                prnMsg('The month close audit could not be recorded. The close was rolled back.', 'error');
            } else {
                DB_Txn_Commit($db);
                prnMsg('Financial month ' . htmlspecialchars($openPeriod['Name'], ENT_QUOTES, 'UTF-8') . ' (' . ConvertSQLDate($periodStart) . ' to ' . ConvertSQLDate($periodEnd) . ') was closed. Ordinary postings dated in this month are now blocked.', 'success');
            }
        }
    }
}

$ForceConfigReload = True; 
include('includes/GetConfig.php');
$ForceConfigReload = False;

  echo '<p class="page_title_text"><img src="'.$RootPath.'/css/'.$Theme.'/images/maintenance.png" title="' . _('Financial Periods') .'" alt="" />'. _('Financial Periods') . '</p>';
  echo '<form autocomplete="off" action="'. htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8').'" method="post" id="FP"><div>';
  echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
  
  $ResultIndex=DB_query("SELECT `start_date`,`end_date`,`Name`,`newyear`,`closed`,`periodno`  
 FROM `financialperiods` order by start_date desc limit 12", $db);
 
  
  echo '<table class="table table-bordered">'
          . '<thead><tr>'
          . '<th>Start date</th>'
          . '<th>End Date</th>'
          . '<th>Name</th>'
          . '<th>First month<br/> of the <br/>Financial <br/>Period</th>'
          . '<th>Period Status</th></tr>'
          . '</thead>';
  
    if(!isset($_POST['ClosingDate'])){
       $selectdate=true;
    }
        
  while($row=DB_fetch_array($ResultIndex)){
       if(isset($selectdate)){
           $_POST['ClosingDate'] = ConvertSQLDate($row['end_date']);
        }
      
      echo sprintf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
           ConvertSQLDate($row['start_date']), ConvertSQLDate($row['end_date']), $row['Name'], 
           (($row['newyear']==true)?'First Month':''), (($row['closed']==true)?'Closed':'Open'));
  }
  
 

echo '<style>
.year-recon{margin:22px 0;padding:22px;border:1px solid #dce3eb;border-radius:14px;background:#fff;box-shadow:0 5px 22px rgba(15,23,42,.06)}
.year-recon h2{margin:0 0 6px;font-size:21px;color:#172b4d}.year-recon .muted{color:#64748b}
.year-recon .metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:18px 0}
.year-recon .metric{padding:15px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc}
.year-recon .metric span{display:block;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#64748b}
.year-recon .metric strong{display:block;margin-top:7px;font-size:22px;color:#0f172a}
.year-recon .status{padding:12px 15px;border-radius:9px;margin:14px 0;font-weight:600}
.year-recon .ok{background:#ecfdf5;color:#047857;border:1px solid #a7f3d0}.year-recon .bad{background:#fff7ed;color:#9a3412;border:1px solid #fed7aa}
.year-recon table{width:100%;border-collapse:collapse;margin-top:12px}.year-recon th,.year-recon td{padding:10px 9px;border-bottom:1px solid #e5eaf0;text-align:left}
.year-recon th{background:#f1f5f9;color:#334155;font-size:12px;text-transform:uppercase}.year-recon .num{text-align:right;font-variant-numeric:tabular-nums}
.year-recon .included{color:#047857;font-weight:600}.year-recon .excluded{color:#b45309;font-weight:600}
.year-recon .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}.year-recon .actions a{display:inline-block;padding:9px 13px;border:1px solid #cbd5e1;border-radius:8px;text-decoration:none;color:#1d4ed8;background:#fff}
@media(max-width:700px){.year-recon{padding:14px;overflow-x:auto}.year-recon table{min-width:760px}}
</style>';
if ($yearEndReconciliationError !== '') {
    echo '<div class="year-recon"><div class="status bad">' . htmlspecialchars($yearEndReconciliationError, ENT_QUOTES, 'UTF-8') . '</div></div>';
}
if ($yearEndReconciliation) {
    $r = $yearEndReconciliation;
    echo '<section class="year-recon"><h2>Year-end reconciliation</h2><div class="muted">Financial year ' . ConvertSQLDate($r['start_date']) . ' to ' . ConvertSQLDate($r['end_date']) . ' · Period ' . (int)$r['periodno'] . '</div>';
    echo '<div class="metrics">';
    echo '<div class="metric"><span>Trading Account result</span><strong>' . number_format($r['trading_profit'], 2) . '</strong></div>';
    echo '<div class="metric"><span>Nominal ledger result</span><strong>' . number_format($r['nominal_profit'], 2) . '</strong></div>';
    echo '<div class="metric"><span>Unreconciled variance</span><strong>' . number_format($r['variance'], 2) . '</strong></div>';
    echo '<div class="metric"><span>Accounts reviewed</span><strong>' . count($r['accounts']) . '</strong></div></div>';
    echo $r['balanced'] ? '<div class="status ok">Reconciled within 0.01. Other year-end controls still apply.</div>' : '<div class="status bad">Not reconciled. Year-end close remains blocked. Never post a balancing amount to Retained Earnings to conceal this difference.</div>';
    echo '<p class="muted">Included: ' . (int)$r['included_count'] . ' accounts · Excluded: ' . (int)$r['excluded_count'] . ' accounts. Functional-currency values use ledger ExchangeRate.</p>';
    echo '<div class="actions"><a href="Setupincomestatement.php">Review Income Statement Setup</a><a href="Setupbalancesheet.php">Review Balance Sheet Setup</a><a href="StockAdjustments.php">Review Stock Adjustments</a><a href="Journal.php">Open General Journal</a></div>';
    echo '<h3>Account-level diagnostics</h3><table><thead><tr><th>Account</th><th>Report code</th><th>Account name</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Net result</th><th class="num">Transactions</th><th>Treatment</th></tr></thead><tbody>';
    foreach ($r['accounts'] as $a) {
        $treatment = $a['included'] ? '<span class="included">Included</span>' : '<span class="excluded">Excluded</span> — ' . htmlspecialchars($a['reason'], ENT_QUOTES, 'UTF-8');
        $ledgerUrl = 'LedgerReports.php?Drill=' . rawurlencode($a['accno']) . '&fromdate=' . rawurlencode(ConvertSQLDate($r['start_date'])) . '&Todate=' . rawurlencode(ConvertSQLDate($r['end_date']));
        echo '<tr><td><a href="' . htmlspecialchars($ledgerUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($a['accno'], ENT_QUOTES, 'UTF-8') . '</a></td><td>' . htmlspecialchars($a['ReportCode'], ENT_QUOTES, 'UTF-8') . '</td><td><a href="' . htmlspecialchars($ledgerUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($a['accdesc'], ENT_QUOTES, 'UTF-8') . '</a></td><td class="num">' . number_format((float)$a['debit_total'], 2) . '</td><td class="num">' . number_format((float)$a['credit_total'], 2) . '</td><td class="num">' . number_format((float)$a['net_result'], 2) . '</td><td class="num"><a href="' . htmlspecialchars($ledgerUrl, ENT_QUOTES, 'UTF-8') . '">' . (int)$a['transaction_count'] . ' view</a></td><td>' . $treatment . '</td></tr>';
    }
    if (!count($r['accounts'])) echo '<tr><td colspan="8">No non-zero or excluded nominal accounts were found.</td></tr>';
    echo '</tbody></table><p class="muted">Correction: amend the source transaction in its originating module, or correct account classification/ranges in Income Statement Setup. Then rerun this read-only reconciliation. No journal is generated by this report.</p></section>';
}

echo '<table class="table table-bordered">';
echo '<tr><td colspan="4"><button type="submit" name="ReconcileYear" value="1">Run Year-end Reconciliation</button></td></tr>';
echo '<tr><td colspan="4">Next Period begins 12 months from :'
   . '<input type="text" class="date" alt="'.$_SESSION['DefaultDateFormat'].'" value="'.ConvertSQLDate($_SESSION['FinancialYearBegins']).'" name="FinancialYearBegins" required="required"/></td></tr></table>';
  echo '<tfoot><tr><td>'
          . '<input type="submit" name="update" value="Refresh"/>'
          . '<input type="submit" name="CloseMonth" value="Close Month"   '
          . ' onclick="return confirm(\''._('Close the earliest open month? Its end date must have passed. New postings to the month will be blocked.').'\');" />'
          . '<input type="submit" name="submit" value="Close and create Financial Period"   '
          . ' onclick="return confirm(\''._('Are you sure you wish to Close this Financial Period. You cannot undo this action ?').'\');" /></td>'
          . '</tr>';
  echo '</tfoot></table>';

echo '</div></form>';

include('includes/footer.inc');


class journalentries {
    var $I; 
    var $JOURNAL;
    var $JournalArray=array();
    
    function __construct() {
          $this->I = $_SESSION['JournalEntryIndexNo'];
    }
    
    function getrates($fromcurrency,$tocurrency){
        
        $FromRate =$this->ExtractRate($fromcurrency);
        $Torate =$this->ExtractRate($tocurrency);
        
        return ($Torate/$FromRate);
    }
    
    function ExtractRate($currbrieve){
        global $db;
        
        $SQLOldRate = "SELECT rate FROM currencies WHERE currabrev = '" .$currbrieve. "'";
        $ResultOldRate = DB_query($SQLOldRate, $db);
        $myrow = DB_fetch_row($ResultOldRate);
        $OldRate = $myrow[0];
                
        return $OldRate;
    }
       
    function GetBankDetails($accountCode){
         Global $db;
         
        $resultindex=DB_query("SELECT `BankAccounts`.`currency`,`currencies`.`rate`
        FROM `bankaccounts` join `currencies` on `BankAccounts`.`currency`=`currencies`.`currabrev` where `accountcode`='".$accountCode."'", $db);
        
        $row=DB_fetch_row($resultindex);
        $BankArray['currency']=$row[0];
        $BankArray['rate']=$row[1];
        
        return $BankArray;
    }
       
    function GetCustomerCurrency($itemcode){
        global $db;
        
        $ResultIndex = DB_query("select `curr_cod` FROM `debtors` where itemcode='".$itemcode."'", $db);
        $rows = DB_fetch_row($ResultIndex);
        $postingGroups['curr_cod'] = $rows[0];
        
        return $postingGroups;
    }
       
    function GetSupplierCurrency($itemcode){
        global $db;
        
        $ResultIndex = DB_query("select `curr_cod` FROM `creditors` where itemcode='".$itemcode."'", $db);
        $rows = DB_fetch_row($ResultIndex);
        $postingGroups['curr_cod'] = $rows[0];
        
        return $postingGroups;
    }
       
    function NextJournal() {
        $_SESSION['JournalEntryIndexNo']++;
        $this->I = $_SESSION['JournalEntryIndexNo'];
 
        $_SESSION['JournalEntryDetails'][$_SESSION['JournalEntryIndexNo']]= 
                    array('account'=>"",
                         'accountdescription'=>"",
                         'balaccount'=>"",
                         'balaccountdescription'=>"",
                         'acctype'=>"",
                         'itemcode'=>"",
                         'amount'=>0.00);
        
        $this->JOURNAL=$_SESSION['JournalEntryDetails'];
              
        return $this->JOURNAL ;
    }
    
    Function NewJournal(){
        $_SESSION['JournalEntryDetails']=array();
        $_SESSION['JournalEntryIndexNo']= 0;
        $this->I = $_SESSION['JournalEntryIndexNo'];
          
        $_SESSION['JournalEntryDetails'][$this->I] =
                    array('account'=>"",
                          'accountdescription'=>"",
                          'balaccount'=>"",
                          'balaccountdescription'=>"",
                          'acctype'=>"",
                          'itemcode'=>"",
                          'amount'=>0.00);
        
        $this->JOURNAL=$_SESSION['JournalEntryDetails'];
        
        return $this->JOURNAL;
    }
    
    Function GetGL($account,$db){
        $array= array();
        
        $ResultIndex = DB_query("SELECT `accno`,`accdesc` FROM `acct` where `accno`='".$account."'", $db);
        $row = DB_fetch_row($ResultIndex);
        
        $array['accno']=$row[0];
        $array['accdesc']=$row[1];
        
        
        return $array;
    }
        
    function PersonalAccounts($itemcode,$type,$db){
        $array= array();
        
        if($type=='debtors'){
             $sql="SELECT `itemcode`,`customer` FROM `debtors` where `itemcode`='".$itemcode."'";
             $ResultIndex = DB_query($sql,$db);
               $row = DB_fetch_row($ResultIndex);
               $array['accno']=$row[0];
               $array['accdesc']=$row[1];
        } 
        
        if($type=='creditors'){
            $sql="SELECT `itemcode`,`customer` FROM `creditors` where `itemcode`='".$itemcode."'";
            $ResultIndex = DB_query($sql,$db);
               $row = DB_fetch_row($ResultIndex);
               $array['accno']=$row[0];
               $array['accdesc']=$row[1];
        }
        
        if($type=='bank'){
               $sql="SELECT `accountcode`,`bankName` FROM `bankaccounts` where `accountcode`='".$itemcode."'";
               $ResultIndex = DB_query($sql,$db);
               $row = DB_fetch_row($ResultIndex);
               $array['accno']=$row[0];
               $array['accdesc']=$row[1];
        }
        
      
        
        
        return $array;
    }
        
    Function GLentries($account,$balaccount,$acctype,$itemcode,$amount){
        Global $db;
        
        $gl = $this->GetGL($account,$db);
        $balgl = $this->GetGL($balaccount,$db);
        $pacct = $this->PersonalAccounts($itemcode,$acctype,$db);
         $_SESSION['JournalEntryDetails'][$this->I] = 
            array('account'=>$gl['accno'],
                  'accountdescription'=>$gl['accdesc'],
                  'balaccount'=>$balgl['accno'],
                  'balaccountdescription'=>$balgl['accdesc'],
                  'acctype'=>$acctype,
                  'itemcode'=>$pacct['accno'],
                  'amount'=>$amount);
        
         $this->set();
         
         $this->JOURNAL = $_SESSION['JournalEntryDetails'];
    }
       
    Function cmbGL($objname,$value){
        Global $db;
        
        $array='<select name="'.$objname.'" onchange="ReloadForm(FP.update)">';
               
        $ResultIndex = DB_query("SELECT `accno`,`accdesc` FROM `acct` where `ReportStyle`=0 and `balance_income`=0 and `inactive`=0 order by accdesc", $db);
        while($row = DB_fetch_array($ResultIndex)){
            $array .='<option value="'.$row['accno'].'" '.(trim($row['accno'])==trim($value)?'selected="selected"':'').'>'.$row['accdesc'].'</option>';
        }
        
        $array .='</select>';
    
        return $array;
    }
    
    Function cmbPL($objname,$value){
        Global $db;
        
        $array='<select name="'.$objname.'" onchange="ReloadForm(FP.update)">';
               
        $ResultIndex = DB_query("SELECT `accno`,`accdesc` FROM `acct` where `ReportStyle`=0 and `balance_income`=1 and `inactive`=0 order by accdesc", $db);
        while($row = DB_fetch_array($ResultIndex)){
            $array .='<option value="'.$row['accno'].'" '.(trim($row['accno'])==trim($value)?'selected="selected"':'').'>'.$row['accdesc'].'</option>';
        }
        
        $array .='</select>';
    
        return $array;
    }
        
    function cmbPersonal($type,$objname,$value){
        Global $db;
              
        $array ='<select name="'.$objname.'"  onchange="ReloadForm(FP.update)">';
        if($type=='debtors'){
            $ResultIndex = DB_query("SELECT `itemcode`,`customer` FROM `debtors` order by customer", $db);
            while($row = DB_fetch_array($ResultIndex)){
             $selected=(trim($row['itemcode']) == trim($value))?'selected="selected"':'';       
               
               $array .='<option value="'.$row['itemcode'].'" '.$selected.'>'.$row['customer'].'</option>';
            }
        
        }
            if($type=='creditors'){
            $ResultIndex = DB_query("SELECT `itemcode`,`customer` FROM `creditors`", $db);
             while($row = DB_fetch_array($ResultIndex)){
                $selected=(trim($row['itemcode']) == trim($value))?'selected="selected"':'';
                
                $array .='<option value="'.$row['itemcode'].'" '.$selected.'>'.$row['customer'].'</option>';
            }
        } 
        
            if($type=='bank'){
            $ResultIndex = DB_query("SELECT `accountcode`,`bankName` FROM `bankaccounts`", $db);
             while($row = DB_fetch_array($ResultIndex)){
                $selected=(trim($row['accountcode']) == trim($value))?'selected="selected"':'';
                
                $array .='<option value="'.$row['accountcode'].'" '.$selected.'>'.$row['bankName'].'</option>';
            }
        }
        
        
          $array .='</select>';
                     
        
        return $array;
    }
       
    function types($objname,$value){
        
        $array = '<select name="'.$objname.'" onchange="ReloadForm(FP.update)"><option></option>'
               . '<option value="debtors" '.($value=='debtors'?'selected="selected"':'').'>Accounts Receivable</option>'
               . '<option value="creditors" '.($value=='creditors'?'selected="selected"':'').'>Accounts Payable</option>'
               . '<option value="bank" '.($value=='bank'?'selected="selected"':'').'>Bank Account</option>'
                . '</select>';
     
       return $array;
    }
    
    function set(){
        
        $this->cmbGL('account'.$this->I,$_POST['account'.$this->I]);
        $this->cmbGL('balaccount'.$this->I,$_POST['balaccount'.$this->I]);
        $this->types('acctype'.$this->I,$_POST['acctype'.$this->I]);
        $this->cmbPersonal($_POST['acctype'.$this->I],'itemcode'.$this->I,$_POST['itemcode'.$this->I]);
  
    }
       
    function ShowTable(){
        if(isset($this->JOURNAL)){
                foreach ($this->JOURNAL as $key => $value) {
                    $NewKey=$key+1;
                    
                    echo sprintf('<tr>'
                        . '<td>%s</td>'
                        . '<td><input type="text" class="date" alt="'.$_SESSION['DefaultDateFormat'].'" value="'.$_POST['ClosingDate'].'" name="ClosingDate" size="10" required="required"/></td>'
                        . '<td>%s</td>'
                        . '<td>%s</td>'
                        . '<td>%s</td>'
                        . '<td>%s</td>'
                        . '<td><input type="text" class="number" name="amount'.$key.'" value="%s" size="10" maxlength="11" readonly="readonly"/></td></tr>',
                        $NewKey,
                        $this->cmbPL('balaccount'.$key,$value['balaccount']),
                        $value['accountdescription'],
                        $this->cmbGL('account'.$key,$value['account']),
                        $value['balaccountdescription'],
                        $value['amount']);

       }
        }
    }
       
    Function PostingGroup($flag,$acount){
        global $db;
        
        switch ($flag) {
            case 1:
                // debtors
                 $SQL="SELECT
                    `postinggroups`.`debtorsaccount`
                    FROM `debtors` 
                    join `postinggroups` on `debtors`.`customerposting`=`postinggroups`.`code`
                    where `itemcode`='".$acount."'";

                break;
            case 2: 
                // creditors
               $SQL="SELECT
                    `arpostinggroups`.creditorsaccount
                    FROM `creditors` 
                    join `arpostinggroups` on `creditors`.`supplierposting`=`arpostinggroups`.`code`
                    where `itemcode`='".$acount."'";

                break;
            case 3: 
                // bank
                $SQL="SELECT `PostingGroup` FROM `dbo`.`BankAccounts` where accountcode='".$acount."'";

                break;
            default:
                break;
        } 
        
        $ResultIndex=DB_query($SQL,$db);
        $pgrow=DB_fetch_row($ResultIndex);
        
        return $pgrow[0];
        
    }
    
    
    Function SaveJournal(){
        Global $db;
        
         $periodno = GetPeriod($_POST['ClosingDate'],$db,false);
         $JOURNAL  = GetNextTransNo(0,$db);
         
         $sql = "SELECT currabrev FROM currencies where `rate`=1";
         $result = DB_query($sql,$db);
         $Curow=DB_fetch_row($result);
         $_POST['currency']=$Curow[0];
                 
       $this->JOURNAL=$_SESSION['JournalEntryDetails'];
       foreach ($this->JOURNAL as $key => $row)  {
           
         if(mb_strlen($row['account'])>0 and mb_strlen($row['balaccount'])>0){
               
           $this->JournalArray[]=  sprintf("INSERT INTO `journalentries`
          (`Docdate`,`JournalNo`,`Currency`,`Dimension_1`,`Dimension_2`,`Account`,`BalAccount`,`transtype`,`itemcode`,`narration`,`amount`)
           VALUES ('%s','%s','%s','%s','%s','%s' ,'%s' ,'%s','%s','%s',%f)", FormatDateForSQL($_POST['ClosingDate']),$_POST['JournalNo'],$_POST['currency'],$_POST['DimensionOne'],$_POST['DimensionTwo'],
           $row['account'], $row['balaccount'], $row['acctype'],$row['itemcode'],$_POST['comments'],$row['amount']);
                          
            $this->JournalArray[]= sprintf("INSERT INTO `generalledger`
           (`journalno`,`Docdate`,`period`,`DocumentNo`,`DocumentType`,`accountcode`,
           `balaccountcode`,`amount`,`currencycode`,`ExchangeRate`,`cutomercode`,`suppliercode` ,
           `bankcode`,`reconcilled`,`narration`,`ExchangeRateDiff`,`VATaccountcode`,`VATamount`,
           `dimension`,`dimension2`) VALUES ('%s','%s','%s','%s','%s','%s','%s',%f,'%s',%f,'%s','%s','%s',
            '%s','%s','%s','%s','%s','%s','%s')", $JOURNAL,FormatDateForSQL($_POST['ClosingDate']),$periodno,
            $_POST['JournalNo'],'0',$row['account'], $row['balaccount'],abs($row['amount']),
            $_POST['currency'],1,(($row['acctype']=='debtors')?$row['itemcode']:''),
            (($row['acctype']=='creditors')?$row['itemcode']:''),(($row['acctype']=='bank')?$row['itemcode']:''),0,
            $_POST['comments'],'0','','0',$_POST['DimensionOne'],$_POST['DimensionTwo'] );
          
         }
          
       }
        
        return  $this->JournalArray;
    }
    
         
}

?>
