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
function _getPeriodDates($yearPeriod)
{
    global $db;
    $yearPeriod = (int)$yearPeriod;
    $lastPeriod = $yearPeriod - 12;

    $sql = "SELECT
                (SELECT MIN(start_date) FROM `financialperiods` WHERE periodno = $yearPeriod) AS cur_start,
                (SELECT MAX(end_date)   FROM `financialperiods` WHERE periodno = $yearPeriod) AS cur_end,
                (SELECT MIN(start_date) FROM `financialperiods` WHERE periodno = $lastPeriod) AS last_start,
                (SELECT MAX(end_date)   FROM `financialperiods` WHERE periodno = $lastPeriod) AS last_end";

    $result = DB_query($sql, $db);
    $row    = DB_fetch_array($result);

    // GUARD: If no dates are returned, the period hasn't been set up
    if (!$row || is_null($row['cur_start'])) {
        return false; 
    }

    // Continue with fetching last year's dates...
    return $row;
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
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$ce')
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate BETWEEN '$cs' AND '$ce')
        END AS debit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$ce')
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate BETWEEN '$cs' AND '$ce')
        END AS credit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$le')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate BETWEEN '$ls' AND '$le')
        END AS debit_Last,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$le')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate BETWEEN '$ls' AND '$le')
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
                         WHERE gl.accountcode = acct.accno AND gl.Docdate BETWEEN '$cs' AND '$ce')
        END AS debit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$ce')
            WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate BETWEEN '$cs' AND '$ce')
        END AS credit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.accountcode = acct.accno AND gl.Docdate BETWEEN '$ls' AND '$le')
        END AS debit_Last,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate BETWEEN '$ls' AND '$le')
        END AS credit_Last";

    $sql = "SELECT " . _acctColumns() . "
            FROM (
                SELECT ReportCode, accdesc, balance_income, ReportStyle, direct,
                       Sale_Purchase_Neither, accno, Calculation,
                       $glColumns
                FROM acct
                WHERE accdesc LIKE '%$escapedFilter%'
                " . _acctGroupOrder() . "
            ) AS acct_data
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
 * Calculate unclosed current-year and comparative net profit from all
 * directly-postable Profit & Loss accounts. Closing journals naturally
 * reduce this amount to zero when they have closed the P&L ledgers.
 *
 * Amounts are returned in credit-minus-debit convention so the caller can
 * add them to the credit side of the retained-earnings ledger.
 */
function DB_RetainedEarningsProfit($yearPeriod)
{
    global $db;

    $dates = _getPeriodDates((int)$yearPeriod);
    if (!$dates) {
        return false;
    }

    $calculate = function ($startDate, $endDate) use ($db) {
        if (empty($startDate) || empty($endDate)) {
            return 0;
        }

        $startDate = mysqli_real_escape_string($db, $startDate);
        $endDate = mysqli_real_escape_string($db, $endDate);
        $sql = "SELECT
                    COALESCE(SUM(CASE WHEN gl.balaccountcode = a.accno
                                      THEN gl.amount * gl.ExchangeRate ELSE 0 END), 0)
                    - COALESCE(SUM(CASE WHEN gl.accountcode = a.accno
                                        THEN gl.amount * gl.ExchangeRate ELSE 0 END), 0) AS net_income
                FROM acct a
                INNER JOIN generalledger gl
                    ON (gl.accountcode = a.accno OR gl.balaccountcode = a.accno)
                   AND gl.Docdate BETWEEN '$startDate' AND '$endDate'
                WHERE a.balance_income = 1
                  AND a.direct = 1";

        $result = DB_query($sql, $db);
        if (!$result) {
            return false;
        }
        $row = DB_fetch_array($result);
        return $row ? (float)$row['net_income'] : 0;
    };

    $currentProfit = $calculate($dates['cur_start'], $dates['cur_end']);
    if ($currentProfit === false) {
        return false;
    }
    $lastProfit = (!empty($dates['last_start']) && !empty($dates['last_end']))
        ? $calculate($dates['last_start'], $dates['last_end'])
        : 0;
    if ($lastProfit === false) {
        return false;
    }

    return array('current' => $currentProfit, 'last' => $lastProfit);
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
                                 WHERE gl.accountcode = acct.accno AND gl.period = '$escapedPeriod')
                END AS debit,
                CASE acct.balance_income
                    WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                                 WHERE gl.balaccountcode = acct.accno AND gl.period <= '$escapedPeriod')
                    WHEN 1 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                                 WHERE gl.balaccountcode = acct.accno AND gl.period = '$escapedPeriod')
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
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$ce')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate BETWEEN '$cs' AND '$ce')
        END AS debit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$ce')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate BETWEEN '$cs' AND '$ce')
        END AS credit,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.accountcode = acct.accno AND gl.Docdate BETWEEN '$ls' AND '$le')
        END AS debit_Last,

        CASE acct.balance_income
            WHEN 0 THEN (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate <= '$cs')
            ELSE         (SELECT SUM(gl.amount * gl.ExchangeRate) FROM `generalledger` gl
                         JOIN `ProjectDimensions` pd ON pd.Code = gl.dimension2
                         WHERE gl.balaccountcode = acct.accno AND gl.Docdate BETWEEN '$ls' AND '$le')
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
                         THEN ft.amount ELSE 0 END)                          AS costtotal,
                SUM(CASE WHEN ft.fixedassettranstype = 'depn'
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
