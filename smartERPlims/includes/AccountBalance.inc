<?php


/**
 * Financial Reporting â€” MySQL Query Functions
 * Compatible: PHP 7.0+, MySQL 5.7+ (DB_Profit_loss_Project requires MySQL 8.0 for WITH RECURSIVE)
 *
 * Replaces MS-SQL stored procedures with direct PHP/MySQL execution.
 * Optimisations applied:
 *  - Stored-procedure overhead removed; queries run directly via DB_query().
 *  - Temporary tables replaced with derived tables / inline SELECT.
 *  - Period date ranges fetched once into PHP variables to avoid
 *    repeated correlated subqueries on financialperiods.
 *  - Cursor-based loops (DB_House_cost, DB_FixedAssets, DB_FixedAssetsRegister)
 *    replaced with set-based JOINs and conditional aggregation.
 *  - All user input sanitised through mysqli_real_escape_string / intval.
 */

// ---------------------------------------------------------------------------
// Internal helpers
// ---------------------------------------------------------------------------

/**
 * Fetch the four period boundary dates for a given periodno.
 * Returns associative array with keys: cur_start, cur_end, last_start, last_end
 * Returns FALSE on failure.
 *
 * @param  int        $yearPeriod
 * @return array|bool
 */
function _getPeriodDates($yearPeriod, &$error = '')
{
    global $db;
    $error = '';
    $yearPeriod = (int)$yearPeriod;


    // Resolve the selected period independently of the preceding year.
    // A first financial year is valid even when no comparative year exists.
    $currentSql = "SELECT COUNT(*) AS month_count,
                          MIN(start_date) AS cur_start,
                          MAX(end_date) AS cur_end
                   FROM `financialperiods`
                   WHERE periodno = $yearPeriod";
    $currentResult = DB_query($currentSql, $db);
    if (!$currentResult) {
        $error = 'The selected financial period could not be queried. Database error: ' . mysqli_error($db);
        return false;
    }

    $current = DB_fetch_array($currentResult);
    if (!$current || (int)$current['month_count'] === 0) {
        $error = 'No financial-period records were found for period number ' . $yearPeriod . '.';
        return false;
    }

    $currentStart = $current['cur_start'];
    $currentEnd = $current['cur_end'];
    if (empty($currentStart) || empty($currentEnd) ||
        $currentStart === '0000-00-00' || $currentEnd === '0000-00-00' ||
        strtotime($currentStart) === false || strtotime($currentEnd) === false ||
        strtotime($currentStart) > strtotime($currentEnd)) {
        $error = 'Period number ' . $yearPeriod . ' has missing or invalid start/end dates.';
        return false;
    }

    $escapedCurrentStart = mysqli_real_escape_string($db, $currentStart);
    $previousSql = "SELECT fp.periodno,
                           MIN(fp.start_date) AS last_start,
                           MAX(fp.end_date) AS last_end
                    FROM `financialperiods` fp
                    INNER JOIN (
                        SELECT periodno, MAX(end_date) AS period_end
                        FROM `financialperiods`
                        WHERE end_date < '$escapedCurrentStart'
                        GROUP BY periodno
                        ORDER BY period_end DESC
                        LIMIT 1
                    ) previous_period ON previous_period.periodno = fp.periodno
                    GROUP BY fp.periodno";
    $previousResult = DB_query($previousSql, $db);
    if (!$previousResult) {
        $error = 'The selected financial year dates were found, but the preceding financial year could not be queried. Database error: ' . mysqli_error($db);
        return false;
    }

    $previous = DB_fetch_array($previousResult);
    $lastStart = ($previous && !empty($previous['last_start'])) ? $previous['last_start'] : null;
    $lastEnd = ($previous && !empty($previous['last_end'])) ? $previous['last_end'] : null;

    // A missing comparative year is not an error for the selected year.
    return array(
        'cur_start' => $currentStart,
        'cur_end' => $currentEnd,
        'last_start' => $lastStart,
        'last_end' => $lastEnd
    );
}

/**
 * Build the four correlated GL CASE blocks shared by most reports.
 * Dates are embedded as literals so MySQL does not re-scan financialperiods
 * on every row of acct.
 *
 * @param  array  $dates  Result from _getPeriodDates()
 * @return string
 */
function _buildGLColumns($dates)
{
    $cs = $dates['cur_start'];
    $ce = $dates['cur_end'];
    $ls = $dates['last_start'];
    $le = $dates['last_end'];

    return "
        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate >= '$cs' AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY)
                           AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS debit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate >= '$cs' AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY)
                           AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS credit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY))
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate >= '$ls' AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY)
                           AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS debit_Last,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY))
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate >= '$ls' AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY)
                           AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS credit_Last";
}

/**
 * Standard SELECT column list used by most account reports.
 *
 * @return string
 */
function _acctColumns()
{
    return "ReportCode, accdesc, balance_income, ReportStyle, direct,
            Sale_Purchase_Neither, accno, debit, credit,
            debit_Last, credit_Last, Calculation";
}

/**
 * Standard GROUP BY / ORDER BY tail shared by most account reports.
 *
 * @return string
 */
function _acctGroupOrder()
{
    return "GROUP BY ReportCode, accdesc, balance_income, ReportStyle,
                     direct, Sale_Purchase_Neither, Calculation, EquityRole, accno
            ORDER BY ReportCode";
}

// ---------------------------------------------------------------------------
// Account Balance Reports
// ---------------------------------------------------------------------------

/**
 * Full chart-of-accounts balance for the selected period (all accounts).
 *
 * @return resource|bool
 */
function DB_AccountBalance()
{
    global $db, $YearPeriod;

    $dates = _getPeriodDates((int)$YearPeriod);
    if (!$dates) {
        return false;
    }

    $sql = "SELECT " . _acctColumns() . "
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation,
                       " . _buildGLColumns($dates) . "
                FROM acct
                " . _acctGroupOrder() . "
            ) AS acct_data
            ORDER BY ReportCode";

    return DB_query($sql, $db);
}

/**
 * Trial-balance view: same as AccountBalance but restricted to ReportStyle = 0.
 *
 * @return resource|bool
 */
function DB_TBalance()
{
    global $db, $YearPeriod;

    $dates = _getPeriodDates((int)$YearPeriod);
    if (!$dates) {
        return false;
    }

    $sql = "SELECT " . _acctColumns() . "
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation,
                       " . _buildGLColumns($dates) . "
                FROM acct
                WHERE ReportStyle = 0
                " . _acctGroupOrder() . "
            ) AS acct_data
            ORDER BY ReportCode";

    return DB_query($sql, $db);
}

/**
 * Account balances filtered by account description.
 *
 * @param  string         $filter  Partial account description (will be escaped).
 * @return resource|bool
 */
function DB_AccountBalance_withfilter($filter = '')
{
    global $db, $YearPeriod;

    $dates         = _getPeriodDates((int)$YearPeriod);
    $escapedFilter = mysqli_real_escape_string($db, $filter);

    if (!$dates) {
        return false;
    }

    $cs = $dates['cur_start'];
    $ce = $dates['cur_end'];
    $ls = $dates['last_start'];
    $le = $dates['last_end'];

    // Note: the original 'withfilter' variant used < (not <=) for
    // balance-sheet debit â€” preserved here for behavioural consistency.
    $glColumns = "
        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate < '$ce')
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate >= '$cs' AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY)
                                    AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS debit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate >= '$cs' AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY)
                                    AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS credit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate >= '$ls' AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY)
                                    AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS debit_Last,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate >= '$ls' AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY)
                                    AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
        END AS credit_Last";

    $sql = "SELECT " . _acctColumns() . "
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation,
                       $glColumns
                FROM acct
                WHERE accdesc LIKE '%$escapedFilter%'
                " . _acctGroupOrder() . "            ) AS acct_data
            ORDER BY ReportCode";

    return DB_query($sql, $db);
}

// ---------------------------------------------------------------------------
// Balance Sheet  (balance_income = 0 only)
// ---------------------------------------------------------------------------

/**
 * Balance sheet accounts only.
 *
 * @return resource|bool
 */
function DB_Balancesheet()
{
    global $db, $YearPeriod;

    $dates = _getPeriodDates((int)$YearPeriod);
    if (!$dates) {
        return false;
    }

    $sql = "SELECT " . _acctColumns() . ", EquityRole
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation, EquityRole,
                       " . _buildGLColumns($dates) . "
                FROM acct
                WHERE balance_income = 0
                " . _acctGroupOrder() . "
            ) AS acct_data
            ORDER BY ReportCode";

    return DB_query($sql, $db);
}

/**
 * A customized Balance Sheet requires exactly one configured retained
 * earnings posting account so current-year earnings have an unambiguous
 * destination in the equity section.
 */
function DB_RetainedEarningsAccountConfigured()
{
    global $db;
    $result = DB_query("SELECT COUNT(*) AS account_count
                        FROM acct
                        WHERE EquityRole = 'retained_earnings'
                          AND balance_income = 0
                          AND direct = 1
                          AND ReportStyle IN (0, 5)", $db);
    if (!$result) {
        return false;
    }
    $row = DB_fetch_array($result);
    return $row && (int)$row['account_count'] === 1;
}

/**
 * Use the same yearly Trading Profit & Loss calculator used by the
 * customized financial report. This includes the configured sales,
 * purchases, opening stock, closing stock and expense sections; a direct
 * sum of P&L ledger balances would omit the stock adjustments.
 *
 * Year-end closing journals are dated on the first day of the next
 * financial year and excluded from nominal P&L calculations. This preserves
 * the completed year's historical Trading Account result while the closing
 * journal increases the Retained Earnings ledger for the new year. The
 * selected year's result is therefore still added to the Retained Earnings
 * line when presenting that year's closing Balance Sheet.
 */
/**
 * Validate the four account ranges used by the Trading Account.
 * Returns true only when every range is configured and resolves to at least
 * one directly postable account in the chart of accounts.
 *
 * @param array $issues Receives user-readable configuration diagnostics.
 * @return bool
 */
function _validateTradingAccountRanges(&$issues)
{
    global $db;
    $issues = array();
    $rangeLabels = array(
        'sales' => 'Sales',
        'stock' => 'Stock (opening and closing)',
        'purchases' => 'Purchases',
        'expense' => 'Expenses'
    );

    $setupResult = DB_query("SELECT * FROM accountsetup LIMIT 1", $db);
    if (!$setupResult) {
        $issues[] = 'The account setup could not be read: ' . mysqli_error($db);
        return false;
    }
    $setup = DB_fetch_array($setupResult);
    if (!$setup) {
        $issues[] = 'No Income Statement Setup record exists. Save the four account ranges first.';
        return false;
    }

    $valid = true;
    foreach ($rangeLabels as $prefix => $label) {
        $fromKey = $prefix . 'from';
        $toKey = $prefix . 'to';
        $from = isset($setup[$fromKey]) ? trim($setup[$fromKey]) : '';
        $to = isset($setup[$toKey]) ? trim($setup[$toKey]) : '';

        if ($from === '' || $to === '') {
            $issues[] = $label . ': both the From and To account codes must be configured.';
            $valid = false;
            continue;
        }

        $escapedFrom = mysqli_real_escape_string($db, $from);
        $escapedTo = mysqli_real_escape_string($db, $to);
        $rangeResult = DB_query(
            "SELECT COUNT(*) AS account_count,
                    COALESCE(SUM(CASE WHEN direct = 1 THEN 1 ELSE 0 END), 0) AS posting_count
             FROM acct
             WHERE ReportCode BETWEEN '$escapedFrom' AND '$escapedTo'",
            $db
        );
        if (!$rangeResult) {
            $issues[] = $label . ': account-range lookup failed: ' . mysqli_error($db);
            $valid = false;
            continue;
        }

        $rangeRow = DB_fetch_array($rangeResult);
        if (!$rangeRow || (int)$rangeRow['account_count'] === 0) {
            $issues[] = $label . ': range ' . $from . ' to ' . $to . ' does not include any chart-of-account entries. Check the ReportCode boundaries.';
            $valid = false;
            continue;
        }
        if ((int)$rangeRow['posting_count'] === 0) {
            $issues[] = $label . ': range ' . $from . ' to ' . $to . ' contains no directly postable ledger accounts; it may contain headings or totals only.';
            $valid = false;
        }
    }

    return $valid;
}

function DB_RetainedEarningsProfit($yearPeriod, &$error = '')
{
    global $YearPeriod;

    $error = '';
    $YearPeriod = (int)$yearPeriod;
    $_POST['Financial_Periods'] = $YearPeriod;

    $dateError = '';
    if (!_getPeriodDates($YearPeriod, $dateError)) {
        $error = $dateError !== '' ? $dateError : 'The selected financial year has no valid date boundaries.';
        return false;
    }

    $rangeIssues = array();
    if (!_validateTradingAccountRanges($rangeIssues)) {
        $error = implode("\n", $rangeIssues);
        return false;
    }

    $calculator = new TradingAccountForYear();
    $calculator->CalYearlydata();

    return array(
        'current' => (float)$calculator->Profit,
        'last' => (float)$calculator->Profit_last
    );
}


/**
 * Build a year-end journal that clears the configured nominal ledger accounts
 * to the configured Retained Earnings account.
 *
 * Stock asset accounts are deliberately excluded: opening and closing stock
 * are incorporated by TradingAccountForYear, while Stock Variance accounts
 * are included through the configured expense range. The journal is allowed
 * only when the nominal-ledger net result reconciles exactly to that report.
 *
 * @return array|bool Closing rows, or FALSE with $error populated.
 */
/**
 * Full year-end reconciliation detail. Uses the same configured ranges and
 * Trading Account calculator as the closing journal; never creates postings.
 */
function DB_YearEndReconciliation($yearPeriod, &$error = '')
{
    global $db, $YearPeriod;
    $error = '';
    $yearPeriod = (int)$yearPeriod;
    $dateError = '';
    $dates = _getPeriodDates($yearPeriod, $dateError);
    if (!$dates || empty($dates['cur_start']) || empty($dates['cur_end'])) {
        $error = $dateError !== '' ? $dateError : 'The selected financial year dates could not be determined.';
        return false;
    }

    $_POST['Financial_Periods'] = $yearPeriod;
    $YearPeriod = $yearPeriod;
    $tradingError = '';
    $trading = DB_RetainedEarningsProfit($yearPeriod, $tradingError);
    if ($trading === false || !isset($trading['current'])) {
        $error = "The Trading Account cannot calculate a complete result.\n";
        $error .= $tradingError !== ''
            ? $tradingError
            : 'The account ranges passed basic validation, but the Trading Account calculation did not return a result. Check the server/database error log and the account-range queries.';
        return false;
    }

    $start = mysqli_real_escape_string($db, $dates['cur_start']);
    $end = mysqli_real_escape_string($db, $dates['cur_end']);
    $sql = "SELECT a.accno, a.accdesc, a.ReportCode, a.direct,
                   a.balance_income,
                   CASE WHEN EXISTS (
                       SELECT 1 FROM accountsetup s
                       WHERE a.ReportCode BETWEEN s.salesfrom AND s.salesto
                          OR a.ReportCode BETWEEN s.purchasesfrom AND s.purchasesto
                          OR a.ReportCode BETWEEN s.expensefrom AND s.expenseto
                   ) THEN 1 ELSE 0 END AS in_statement_range,
                   COALESCE(SUM(CASE WHEN gl.accountcode = a.accno
                                     THEN gl.amount * gl.ExchangeRate ELSE 0 END), 0) AS debit_total,
                   COALESCE(SUM(CASE WHEN gl.balaccountcode = a.accno
                                     THEN gl.amount * gl.ExchangeRate ELSE 0 END), 0) AS credit_total,
                   COUNT(gl.Docdate) AS transaction_count
            FROM acct a
            LEFT JOIN generalledger gl
              ON (gl.accountcode = a.accno OR gl.balaccountcode = a.accno)
             AND gl.Docdate >= '$start'
             AND gl.Docdate < DATE_ADD('$end', INTERVAL 1 DAY)
             AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%')
            WHERE a.balance_income = 1
            GROUP BY a.accno, a.accdesc, a.ReportCode, a.direct, a.balance_income
            ORDER BY a.ReportCode, a.accno";
    $result = DB_query($sql, $db);
    if (!$result) {
        $error = 'The nominal ledger account balances could not be loaded.';
        return false;
    }

    $accounts = array();
    $nominalProfit = 0.0;
    $includedCount = 0;
    $excludedCount = 0;
    while ($row = DB_fetch_array($result)) {
        $debit = (float)$row['debit_total'];
        $credit = (float)$row['credit_total'];
        $net = $credit - $debit;
        $inRange = (int)$row['in_statement_range'] === 1;
        $postable = (int)$row['direct'] === 1;
        $included = $inRange && $postable;
        $reason = '';
        if (!$postable) {
            $reason = 'Header/group account — not directly postable';
        } elseif (!$inRange) {
            $reason = 'Outside configured Sales, Purchases and Expenses ranges';
        }
        if ($included) {
            $nominalProfit += $net;
            $includedCount++;
        } else {
            $excludedCount++;
        }
        if (abs($debit) > 0.004 || abs($credit) > 0.004 || !$included) {
            $row['net_result'] = $net;
            $row['included'] = $included;
            $row['reason'] = $reason;
            $accounts[] = $row;
        }
    }

    $tradingProfit = (float)$trading['current'];
    $variance = $tradingProfit - $nominalProfit;
    return array(
        'periodno' => $yearPeriod,
        'start_date' => $dates['cur_start'],
        'end_date' => $dates['cur_end'],
        'trading_profit' => $tradingProfit,
        'nominal_profit' => $nominalProfit,
        'variance' => $variance,
        'balanced' => abs($variance) <= 0.01,
        'accounts' => $accounts,
        'included_count' => $includedCount,
        'excluded_count' => $excludedCount
    );
}

function DB_BuildYearEndClosingEntries($yearPeriod, &$error = '')
{
    global $db, $YearPeriod;

    $error = '';
    $yearPeriod = (int)$yearPeriod;

    $dates = _getPeriodDates($yearPeriod);
    if (!$dates || empty($dates['cur_start']) || empty($dates['cur_end'])) {
        $error = 'The financial year dates could not be determined.';
        return false;
    }

    if (!DB_RetainedEarningsAccountConfigured()) {
        $error = 'Configure exactly one directly-postable Retained Earnings account in Balance Sheet Setup before closing the year.';
        return false;
    }

    $retainedResult = DB_query("SELECT accno, accdesc FROM acct
                                WHERE EquityRole = 'retained_earnings'
                                  AND balance_income = 0
                                  AND direct = 1
                                  AND ReportStyle IN (0, 5)", $db);
    $retained = $retainedResult ? DB_fetch_array($retainedResult) : false;
    if (!$retained) {
        $error = 'The configured Retained Earnings account could not be loaded.';
        return false;
    }

    $start = mysqli_real_escape_string($db, $dates['cur_start']);
    $end = mysqli_real_escape_string($db, $dates['cur_end']);
    $retainedAccount = trim($retained['accno']);

    $sql = "SELECT a.accno, a.accdesc,
                   COALESCE(SUM(CASE WHEN gl.accountcode = a.accno
                                     THEN gl.amount * gl.ExchangeRate ELSE 0 END), 0) AS debit_total,
                   COALESCE(SUM(CASE WHEN gl.balaccountcode = a.accno
                                     THEN gl.amount * gl.ExchangeRate ELSE 0 END), 0) AS credit_total
            FROM acct a
            LEFT JOIN generalledger gl
                   ON (gl.accountcode = a.accno OR gl.balaccountcode = a.accno)
                  AND gl.Docdate >= '$start' AND gl.Docdate < DATE_ADD('$end', INTERVAL 1 DAY)
                  AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%')
            WHERE a.balance_income = 1
              AND a.direct = 1
              AND EXISTS (
                  SELECT 1 FROM accountsetup s
                  WHERE a.ReportCode BETWEEN s.salesfrom AND s.salesto
                     OR a.ReportCode BETWEEN s.purchasesfrom AND s.purchasesto
                     OR a.ReportCode BETWEEN s.expensefrom AND s.expenseto
              )
            GROUP BY a.accno, a.accdesc
            ORDER BY a.accno";
    $result = DB_query($sql, $db);
    if (!$result) {
        $error = 'The nominal ledger balances could not be read for year-end reconciliation.';
        return false;
    }

    $entries = array();
    $nominalProfit = 0.0;
    while ($row = DB_fetch_array($result)) {
        $debit = (float)$row['debit_total'];
        $credit = (float)$row['credit_total'];
        $netDebit = $debit - $credit;
        $nominalProfit -= $netDebit;

        if (abs($netDebit) < 0.005) {
            continue;
        }

        if ($netDebit > 0) {
            // Debit-balance nominal account: debit Retained Earnings,
            // credit the nominal account to clear its balance.
            $entries[] = array(
                'account' => $retainedAccount,
                'balaccount' => $row['accno'],
                'acctype' => 'GL',
                'itemcode' => '',
                'amount' => abs($netDebit)
            );        } else {
            // Credit-balance nominal account: debit the nominal account,
            // credit Retained Earnings.
            $entries[] = array(
                'account' => $row['accno'],
                'balaccount' => $retainedAccount,
                'acctype' => 'GL',
                'itemcode' => '',
                'amount' => abs($netDebit)
            );
        }
    }

    // The same calculator used by the Trading Account is the authority for
    // annual profit, including opening stock, closing stock and expenses.
    $YearPeriod = $yearPeriod;
    $_POST['Financial_Periods'] = $yearPeriod;
    $profit = DB_RetainedEarningsProfit($yearPeriod);
    if ($profit === false || !isset($profit['current'])) {
        $error = 'The Trading Account could not calculate a complete annual result. Check the configured sales, stock, purchases and expense ranges.';
        return false;
    }

    $calculatedProfit = (float)$profit['current'];
    if (abs($nominalProfit - $calculatedProfit) > 0.01) {
        $error = 'Year-end close blocked: nominal ledger balances (' .
                 number_format($nominalProfit, 2) .
                 ') do not reconcile to Trading Account profit (' .
                 number_format($calculatedProfit, 2) .
                 '). Review stock variance postings and the Income Statement account ranges.';
        return false;
    }

    return array(
        'entries' => $entries,
        'profit' => $calculatedProfit,
        'nominal_profit' => $nominalProfit,
        'start_date' => $dates['cur_start'],
        'end_date' => $dates['cur_end'],
        'retained_account' => $retainedAccount
    );
}

// ---------------------------------------------------------------------------
// Profit & Loss  (balance_income = 1 only)
// ---------------------------------------------------------------------------

/**
 * Profit & Loss accounts only.
 *
 * @return resource|bool
 */
function DB_Profit_loss()
{
    global $db, $YearPeriod;

    $dates = _getPeriodDates((int)$YearPeriod);
    if (!$dates) {
        return false;
    }

    $sql = "SELECT " . _acctColumns() . "
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation,
                       " . _buildGLColumns($dates) . "
                FROM acct
                WHERE balance_income = 1
                  AND EXISTS (
                      SELECT 1
                      FROM accountsetup setup
                      WHERE acct.ReportCode BETWEEN setup.salesfrom AND setup.salesto
                         OR acct.ReportCode BETWEEN setup.purchasesfrom AND setup.purchasesto
                         OR acct.ReportCode BETWEEN setup.expensefrom AND setup.expenseto
                  )
                " . _acctGroupOrder() . "
            ) AS acct_data
            ORDER BY ReportCode";

    return DB_query($sql, $db);
}

// ---------------------------------------------------------------------------
// Profit & Loss â€” by Period / Month
// ---------------------------------------------------------------------------

/**
 * P&L for a specific period/month.
 * Balance-sheet accounts (balance_income=0): cumulative up to period.
 * P&L accounts (balance_income=1): current period only.
 *
 * @return resource|bool
 */
function DB_Profit_loss_by_month()
{
    global $db, $periodno;

    $escapedPeriod = mysqli_real_escape_string($db, $periodno);

    $sql = "SELECT
                ReportCode,
                accdesc,
                balance_income,
                ReportStyle,
                direct,
                Sale_Purchase_Neither,
                accno,
                CASE acct.balance_income
                    WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                                 WHERE gl.accountcode = acct.accno AND gl.period <= '$escapedPeriod')
                    WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                                 WHERE gl.accountcode = acct.accno AND gl.period = '$escapedPeriod'
                                          AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
                END AS debit,
                CASE acct.balance_income
                    WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                                 WHERE gl.balaccountcode = acct.accno AND gl.period <= '$escapedPeriod')
                    WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                                 WHERE gl.balaccountcode = acct.accno AND gl.period = '$escapedPeriod'
                                          AND (gl.narration IS NULL OR gl.narration NOT LIKE 'YEAR-END CLOSE periodno=%'))
                END AS credit,
                NULL AS debit_Last,
                NULL AS credit_Last,
                Calculation
            FROM acct
            WHERE balance_income = 1
            " . _acctGroupOrder();

    return DB_query($sql, $db);
}

// ---------------------------------------------------------------------------
// Profit & Loss â€” filtered by Project Dimension  (requires MySQL 8.0+)
// ---------------------------------------------------------------------------

/**
 * P&L filtered by a project dimension and all its child dimensions.
 * Requires MySQL 8.0+ for the WITH RECURSIVE CTE.
 *
 * @return resource|bool
 */
function DB_Profit_loss_Project()
{
    global $db, $YearPeriod, $ProjectSelected;

    $dates          = _getPeriodDates((int)$YearPeriod);
    $escapedProject = mysqli_real_escape_string($db, $ProjectSelected);

    if (!$dates) {
        return false;
    }

    $cs = $dates['cur_start'];
    $ce = $dates['cur_end'];
    $ls = $dates['last_start'];
    $le = $dates['last_end'];

    $glColumnsProject = "
        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate >= '$cs' AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
        END AS debit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate >= '$cs' AND gl.Docdate < DATE_ADD('$ce', INTERVAL 1 DAY))
        END AS credit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate >= '$ls' AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY))
        END AS debit_Last,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate >= '$ls' AND gl.Docdate < DATE_ADD('$le', INTERVAL 1 DAY))
        END AS credit_Last";

    $sql = "WITH RECURSIVE ProjectDimensions AS (
                SELECT Code, Dimension, parent
                FROM `dimensions`
                WHERE  Code = '$escapedProject'

                UNION ALL

                SELECT child.Code, child.Dimension, child.parent
                FROM `dimensions` child
                INNER JOIN `ProjectDimensions` pd ON child.parent = pd.Code
            )
            SELECT " . _acctColumns() . "
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation,
                       $glColumnsProject
                FROM acct
                WHERE balance_income = 1
                " . _acctGroupOrder() . "
            ) AS acct_data
            ORDER BY ReportCode";

    return DB_query($sql, $db);
}

// ---------------------------------------------------------------------------
// House / Project Cost Summary  (cursor replaced with set-based JOIN)
// ---------------------------------------------------------------------------

/**
 * Project cost summary: expenses and committed purchase orders
 * for a project dimension and its immediate children.
 *
 * @param  string         $projectSelected
 * @return resource|bool
 */
function DB_House_cost($projectSelected)
{
    global $db;

    $escapedProject = mysqli_real_escape_string($db, $projectSelected);

    $sql = "SELECT
                d.Code,
                d.Dimension                                                    AS BudgetName,
                NULL                                                           AS BudgetAmount,
                IFNULL(SUM(DISTINCT gl.amount), 0)                            AS Expeses,
                IFNULL(SUM(DISTINCT pl.invoiceamount), 0)                     AS Committed,
                IFNULL(SUM(DISTINCT gl.amount), 0)
                    + IFNULL(SUM(DISTINCT pl.invoiceamount), 0)               AS Total,
                NULL                                                           AS Balance,
                NULL                                                           AS percent
            FROM `dimensions` d

            LEFT JOIN `generalledger` gl
                   ON gl.dimension2 = d.Code
                  AND gl.accountcode IN (SELECT accno FROM acct WHERE balance_income = 1)

            LEFT JOIN `purchaseheader` ph
                   ON ph.Dimension_2  = d.Code
                  AND ph.released     = 1
                  AND ph.documenttype = 18

            LEFT JOIN `purchaseline` pl
                   ON pl.documenttype = ph.documenttype
                  AND pl.documentno   = ph.documentno

            WHERE d.Code   = '$escapedProject'
               OR d.parent = '$escapedProject'

            GROUP BY d.Code, d.Dimension
            ORDER BY d.Code";

    return DB_query($sql, $db);
}

// ---------------------------------------------------------------------------
// Fixed Assets Schedule  (cursor replaced with conditional aggregation)
// ---------------------------------------------------------------------------

/**
 * Fixed assets schedule as at a given process date.
 * Uses $_POST['ProcessDate'] via FormatDateForSQL().
 *
 * @return resource|bool
 */
function DB_FixedAssets()
{
    global $db;

    $processDate = FormatDateForSQL($_POST['ProcessDate']);

    $sql = "SELECT
                fa.assetid,
                fa.description,
                fa.longdescription,
                fa.assetcategoryid,
                fac.categorydescription,
                fa.serialno,
                fa.assetlocation                                              AS locationdescription,
                MIN(CASE WHEN ft.fixedassettranstype = 'cost'
                          AND ft.transdate <= '$processDate'
                         THEN ft.transdate END)                              AS transdate,
                SUM(CASE WHEN ft.fixedassettranstype = 'cost'
                          AND ft.transdate <= '$processDate'
                         THEN ft.amount ELSE 0 END)                          AS costtotal,                SUM(CASE WHEN ft.fixedassettranstype = 'depn'
                          AND ft.transdate <= '$processDate'
                         THEN ft.amount ELSE 0 END)                          AS depnbfwd,
                fa.depntype,
                fa.depnrate
            FROM fixedassets fa
            LEFT JOIN fixedassetcategories fac ON fac.categoryid = fa.assetcategoryid
            LEFT JOIN fixedassettrans ft        ON ft.assetid    = fa.assetid
            WHERE fa.disposaldate IS NULL
            GROUP BY
                fa.assetid,
                fa.description,
                fa.longdescription,
                fa.assetcategoryid,
                fac.categorydescription,
                fa.serialno,
                fa.assetlocation,
                fa.depntype,
                fa.depnrate
            ORDER BY fa.assetcategoryid ASC";

    return DB_query($sql, $db);
}

// ---------------------------------------------------------------------------
// Fixed Assets Register  (cursor replaced with conditional aggregation)
// ---------------------------------------------------------------------------

/**
 * Fixed assets register for a date range with opening balances,
 * period movements, unit counts and hire figures.
 * Uses $_POST keys: FromDate, ToDate, AssetCategory, AssetID, AssetLocation.
 *
 * @return resource|bool
 */
function DB_FixedAssetsRegister()
{
    global $db;

    $dateFrom      = FormatDateForSQL($_POST['FromDate']);
    $dateTo        = FormatDateForSQL($_POST['ToDate']);
    $assetCategory = mysqli_real_escape_string($db, $_POST['AssetCategory']);
    $assetID       = mysqli_real_escape_string($db, $_POST['AssetID']);
    $assetLocation = mysqli_real_escape_string($db, $_POST['AssetLocation']);

    // Build optional LIKE predicates â€” pass '%' in the POST field to mean "all".
    $catFilter = ($assetCategory !== '%')
        ? "AND fa.assetcategoryid LIKE '$assetCategory'" : '';
    $idFilter  = ($assetID !== '%')
        ? "AND fa.assetid LIKE '$assetID'" : '';
    $locFilter = ($assetLocation !== '%')
        ? "AND fa.assetlocation LIKE '$assetLocation'" : '';

    $sql = "SELECT
                fa.assetid,
                fa.description,
                fa.longdescription,
                fa.assetcategoryid,
                fac.categorydescription,
                fa.serialno,
                fa.assetlocation                                              AS locationdescription,
                MIN(CASE WHEN ft.fixedassettranstype = 'cost'
                          AND ft.transdate >= '$dateFrom'
                         THEN ft.transdate END)                              AS datepurchased,

                -- Opening balances (before period start)
                SUM(CASE WHEN ft.fixedassettranstype = 'cost'
                          AND ft.transdate < '$dateFrom'
                         THEN ft.amount ELSE 0 END)                          AS costbfwd,
                SUM(CASE WHEN ft.fixedassettranstype = 'depn'
                          AND ft.transdate < '$dateFrom'
                         THEN ft.amount ELSE 0 END)                          AS depnbfwd,

                -- Period movements
                SUM(CASE WHEN ft.fixedassettranstype = 'cost'
                          AND ft.transdate BETWEEN '$dateFrom' AND '$dateTo'
                         THEN ft.amount ELSE 0 END)                          AS periodadditions,
                SUM(CASE WHEN ft.fixedassettranstype = 'depn'
                          AND ft.transdate BETWEEN '$dateFrom' AND '$dateTo'
                         THEN ft.amount ELSE 0 END)                          AS perioddepn,
                SUM(CASE WHEN ft.fixedassettranstype = 'disposal'
                          AND ft.transdate BETWEEN '$dateFrom' AND '$dateTo'
                         THEN ft.amount ELSE 0 END)                          AS perioddisposal,

                -- Unit counts to end of period
                SUM(CASE WHEN ft.fixedassettranstype = 'cost'
                          AND ft.transdate <= '$dateTo'
                         THEN ft.units ELSE 0 END)                           AS pcs,
                SUM(CASE WHEN ft.fixedassettranstype = 'Hired'
                          AND ft.transdate <= '$dateTo'
                         THEN ft.units ELSE 0 END)                           AS Hiredout

            FROM fixedassets fa
            LEFT JOIN fixedassetcategories fac ON fac.categoryid = fa.assetcategoryid
            LEFT JOIN fixedassettrans ft        ON ft.assetid    = fa.assetid

            WHERE 1 = 1
              $catFilter
              $idFilter
              $locFilter

            GROUP BY
                fa.assetid,
                fa.description,
                fa.longdescription,
                fa.assetcategoryid,
                fac.categorydescription,
                fa.serialno,
                fa.assetlocation
            ORDER BY fa.assetcategoryid, fa.assetid ASC";

    return DB_query($sql, $db);
}