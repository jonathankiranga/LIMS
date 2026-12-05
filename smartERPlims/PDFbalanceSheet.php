<?php 
include('includes/session.inc');
include('includes/CurrenciesArray.php'); // To get the currency name from the currency code.
include('includes/chartbalancing.inc'); // To get the currency name from the currency code.
include('includes/AccountBalance.inc');

$Title = _('Balance Sheet');
$reportnames = array();
$reportnames['1']="Balance Sheet";

if(isset($_POST['trailbalance'])){
    
    if(isset($_POST['format']) && $_POST['format']=='2'){
        RawBalancesheet();
    } else {
        if($_POST['output']=='1'){
            CustomizedBalanceSheet();
        }else{
            Showhtml();
        }
    }
    
} else {
    
 include('includes/header.inc');
 include_once('includes/FinancialReportLayout.inc');
 FinancialReportStyles();
  $FR = new financialperiods();
  echo '<p class="page_title_text"><img src="'.$RootPath.'/css/'.$Theme.'/images/reports.png" title="' . _('Balance Sheet') .'" alt="" />' . _('Balance Sheet') . '</p>';
  echo '<form class="financial-report-form" autocomplete="off" action="'. htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8').'" method="post"><input autocomplete="false" name="hidden" type="text" style="display:none;"><div>';
  echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '"/>';
  echo '<table  class="financial-report-table table table-bordered"><tr><td>Reporting Period</td></tr>';
  $FR->Get();
  echo '<tr><td>Select Report Format</td><td><select name="format">'
       . '<option value="1">Customized</option>'
       . '<option value="2">Raw</option></select></td></tr>';
   echo '<tr><td>Select Report Output</td><td>'
            . '<select name="output">'
            . '<option value="1">PDF</option>'
            . '<option value="2">HTML/EXCEL</option>'
            . '</select>'
            . '</td></tr>';
  echo '<tr><td colspan="2"><input type="submit" name="trailbalance" value="Print Balance Sheet"/>'
       . '</td></tr></table>';
  echo '</div></form>';
  
  
include('includes/footer.inc');
    
}

Function Addline(){
    global $Page_Width,
            $Right_Margin,
            $YPos,$pdf,
            $Left_Margin,
            $line_height,
            $lastrow,$firstrowpos;
    
    $YPos -= $line_height ;
         if($YPos < ($lastrow+$line_height)){
            $pdf->line($Page_Width-$Right_Margin,$YPos,$Left_Margin,$YPos);
            include('includes/PDFpandlheader.inc');
            $YPos=$firstrowpos;
         }
}    

Function RawBalancesheet(){
    global $db,$reportnames;
    
    $headerName = $reportnames['1'];
    $PaperSize='A4';
    include('includes/PDFStarter.php');
    
    
    $Result=DB_query("Select min(B.`start_date`),max(B.End_date)
    from `financialperiods` B where B.periodno='".$_POST['Financial_Periods']."'",$db);
    $finacialdates=DB_fetch_row($Result);   
    
    $pdf->addInfo('Title',_('Financial Reports'));
    $pdf->addInfo('Subject',_('Accounts'));
    $pdf->addInfo('Creator',_('SmartERP'));
     
    $FontSize = 15;
    $PageNumber = 0;
    $line_height = 12;
        
    include('includes/PDFpandlheader.inc');
    
     $YPos = $firstrowpos;
     $FontSize = 11;
     $amount   = 0;
     $lastYear = 0;
     
    
    $YearPeriod = $_POST['Financial_Periods'];
    $ResultsX = DB_AccountBalance();
         
   while($rowspl = DB_fetch_array($ResultsX)){
       $ClassCalc = new Calculator();
       $amount = $ClassCalc->Get($rowspl);
       $lastYear = $ClassCalc->Get_lastyear();
       if (($rowspl['ReportStyle'] == 0 || $rowspl['ReportStyle'] == 5) && abs((float)$amount) < 0.00001 && abs((float)$lastYear) < 0.00001) { continue; }
        
        switch ($rowspl['ReportStyle']) {
           case 0:
                $accdesc= ucfirst($rowspl['accdesc']);
                $FontSize=8;
               break;
           default:
                 $accdesc=$rowspl['accdesc'];
                 $FontSize=9;
               break;
       }
         
       if($rowspl['ReportStyle']==0 || $rowspl['ReportStyle']==5 || $rowspl['ReportStyle']==2 || $rowspl['ReportStyle']==4){
           
            if($rowspl['ReportStyle']==4 || $rowspl['ReportStyle']==2){
                 Addline(); 
                $LeftOvers = $pdf->addTextWrap(42,$YPos,250, $FontSize,$accdesc,'left');
            }else{
                 $LeftOvers = $pdf->addTextWrap(50,$YPos,250, $FontSize,$accdesc,'left');
            }
            
         $Diplay =($amount==0)?'': number_format($amount,0);         
         $LeftOvers = $pdf->addTextWrap(360,$YPos,100, $FontSize,$Diplay,'right');
        
         $DiplayOne =($lastYear==0)?'': number_format($lastYear,0);  
         $LeftOvers = $pdf->addTextWrap(420,$YPos,100, $FontSize,$DiplayOne,'right');
          
       } 
       else {
           $LeftOvers = $pdf->addTextWrap(42,$YPos,250, $FontSize,$accdesc,'left');
            Addline();
       }
                                       
      Addline(); 
     }
                                                
   $pdf->OutputI($_SESSION['DatabaseName'] . '_' ._('BalanceSheet'). '_' . date('Y-m-d').'.pdf');
   $pdf->__destruct();
}
       
Function CustomizedBalanceSheet(){
    global $db,$YearPeriod,$reportnames;
    $YearPeriod = isset($_POST['Financial_Periods']) ? (int)$_POST['Financial_Periods'] : 0;
    if (!DB_RetainedEarningsAccountConfigured()) {
        prnMsg('Configure exactly one Retained Earnings posting account in Balance Sheet Setup before printing the customized Balance Sheet.', 'error');
        return;
    }
    $retainedEarningsProfit = DB_RetainedEarningsProfit($YearPeriod);
    if ($retainedEarningsProfit === false) {
        prnMsg('Unable to calculate retained earnings because the selected financial period or General Ledger data could not be read.', 'error');
        return;
    }

    $headerName = $reportnames['1'];
    $PaperSize='A4';
    include('includes/PDFStarter.php');

    $Result=DB_query("SELECT min(B.`start_date`),max(B.End_date) FROM `financialperiods` B WHERE B.periodno='" . (int)$YearPeriod . "'",$db);
    $finacialdates=DB_fetch_row($Result);

    $pdf->addInfo('Title',_('Financial Reports'));
    $pdf->addInfo('Subject',_('Accounts'));
    $pdf->addInfo('Creator',_('SmartERP'));

    $FontSize = 15;
    $PageNumber = 0;
    $line_height = 13;
    include('includes/PDFpandlheader.inc');

    $YPos = $firstrowpos;
    $ClassCalc = new Calculator();
    $ClassCalc->Reset();
    $ResultsX = DB_Balancesheet();

    if ($ResultsX) {
        while ($rowspl = DB_fetch_array($ResultsX)) {
            if (isset($rowspl['EquityRole']) && $rowspl['EquityRole'] === 'retained_earnings') {
                // The ledger balance already includes posted closing journals.
                // Add only the remaining P&L balance, so a closed P&L is not counted twice.
                $rowspl['credit'] = (float)$rowspl['credit'] + (float)$retainedEarningsProfit['current'];
                $rowspl['credit_Last'] = (float)$rowspl['credit_Last'] + (float)$retainedEarningsProfit['last'];
            }
            $AMOUNT = $ClassCalc->Get($rowspl);
            $AMOUNT_Last = $ClassCalc->Get_lastyear();

            if (($rowspl['ReportStyle'] == 0 || $rowspl['ReportStyle'] == 5)
                && abs((float)$AMOUNT) < 0.00001
                && abs((float)$AMOUNT_Last) < 0.00001) {
                continue;
            }

            $accdesc = ucfirst($rowspl['accdesc']);
            $FontSize = ($rowspl['ReportStyle'] == 0 || $rowspl['ReportStyle'] == 5) ? 9 : 10;
            $hasAmount = in_array((int)$rowspl['ReportStyle'], array(0, 2, 4, 5), true);

            if ($rowspl['ReportStyle'] == 2 || $rowspl['ReportStyle'] == 4) {
                $YPos -= $line_height;
                $pdf->addTextWrap(42, $YPos, 250, $FontSize, $accdesc, 'left');
            } elseif ($hasAmount) {
                $pdf->addTextWrap(50, $YPos, 250, $FontSize, $accdesc, 'left');
            } else {
                $pdf->addTextWrap(42, $YPos, 250, $FontSize, $accdesc, 'left');
            }

            if ($hasAmount) {
                $currentDisplay = (abs((float)$AMOUNT) < 0.00001) ? '' : number_format($AMOUNT, 0);
                $lastDisplay = (abs((float)$AMOUNT_Last) < 0.00001) ? '' : number_format($AMOUNT_Last, 0);
                $pdf->addTextWrap(320, $YPos, 100, $FontSize, $currentDisplay, 'right');
                $pdf->addTextWrap(420, $YPos, 100, $FontSize, $lastDisplay, 'right');
            }

            $YPos -= $line_height;
            if ($YPos < ($lastrow + $line_height)) {
                $pdf->line($Page_Width-$Right_Margin, $YPos, $Left_Margin, $YPos);
                include('includes/PDFpandlheader.inc');
                $YPos = $firstrowpos;
            }
        }
    }

    $pdf->OutputI($_SESSION['DatabaseName'] . '_' . _('BalanceSheet_Year') . '_' . date('Y-m-d') . '.pdf');
    $pdf->__destruct();
}

Function Showhtml(){
    Global $db,$YearPeriod;

    include('includes/header.inc');
    include_once('includes/FinancialReportLayout.inc');
    FinancialReportStyles();

    $YearPeriod = isset($_POST['Financial_Periods']) ? (int)$_POST['Financial_Periods'] : 0;
    if (!DB_RetainedEarningsAccountConfigured()) {
        prnMsg('Configure exactly one Retained Earnings posting account in Balance Sheet Setup before viewing the customized Balance Sheet.', 'error');
        include('includes/footer.inc');
        return;
    }
    $Result = DB_query("SELECT min(B.`start_date`),max(B.End_date) FROM `financialperiods` B WHERE B.periodno='" . (int)$YearPeriod . "'", $db);
    $finacialdates = DB_fetch_row($Result);

    echo '<div class="centre">Balance Sheet</div>'
       . '<div class="centre">' . _('From :') . ConvertSQLDate($finacialdates[0]) . _(' To :') . ConvertSQLDate($finacialdates[1]) . '</div>'
       . '<div class="container"><table class="financial-report-table table-striped table-bordered" id="GL">'
       . '<tr><th>ACCOUNT</th><th class="number">This Year</th><th class="number">Last Year</th></tr>';

    $ClassCalc = new Calculator();
    $ClassCalc->Reset();
    $retainedEarningsProfit = DB_RetainedEarningsProfit($YearPeriod);
    if ($retainedEarningsProfit === false) {
        prnMsg('Unable to calculate retained earnings because the selected financial period or General Ledger data could not be read.', 'error');
        include('includes/footer.inc');
        return;
    }
    $ResultsX = DB_Balancesheet();

    if ($ResultsX) {
        while ($rowspl = DB_fetch_array($ResultsX)) {
            if (isset($rowspl['EquityRole']) && $rowspl['EquityRole'] === 'retained_earnings') {
                $rowspl['credit'] = (float)$rowspl['credit'] + (float)$retainedEarningsProfit['current'];
                $rowspl['credit_Last'] = (float)$rowspl['credit_Last'] + (float)$retainedEarningsProfit['last'];
            }
            $amount = $ClassCalc->Get($rowspl);
            $amountLast = $ClassCalc->Get_lastyear();

            if (($rowspl['ReportStyle'] == 0 || $rowspl['ReportStyle'] == 5)
                && abs((float)$amount) < 0.00001
                && abs((float)$amountLast) < 0.00001) {
                continue;
            }

            $description = htmlspecialchars(ucfirst($rowspl['accdesc']), ENT_QUOTES, 'UTF-8');
            $currentDisplay = (abs((float)$amount) < 0.00001) ? '' : number_format($amount, 0);
            $lastDisplay = (abs((float)$amountLast) < 0.00001) ? '' : number_format($amountLast, 0);

            if ($rowspl['ReportStyle'] == 0 || $rowspl['ReportStyle'] == 5) {
                echo '<tr><td> ' . $description . '</td><td class="number">' . $currentDisplay . '</td><td class="number">' . $lastDisplay . '</td></tr>';
            } elseif ($rowspl['ReportStyle'] == 2 || $rowspl['ReportStyle'] == 4) {
                echo '<tr><td><strong>' . $description . '</strong></td><td class="number"><strong>' . $currentDisplay . '</strong></td><td class="number"><strong>' . $lastDisplay . '</strong></td></tr>';
            } elseif ($rowspl['ReportStyle'] == 1 || $rowspl['ReportStyle'] == 3) {
                echo '<tr><td colspan="3"><strong>' . $description . '</strong></td></tr>';
            }
        }
    }

    echo '</table></div>';
    echo '<input type="button" onclick="tableToExcel(\'GL\',\'Balance Sheet\')" value="Export to Excel">';
    include('includes/footer.inc');
}

?>
