<?php 
include('includes/session.inc');
include('includes/CurrenciesArray.php'); // To get the currency name from the currency code.
include('includes/chartbalancing.inc'); // To get the currency name from the currency code.
include('includes/AccountBalance.inc');

$Title = _('Print Profit and loss By Project');
$reportnames = array();
$reportnames['Profit_loss'] = 'INCOME STATEMENT BY PROJECT';

if(isset($_POST['trailbalance'])){
    
   if(isset($_POST['output']) && $_POST['output']==1){
       original();
    } else {
       originalhtml();
    }

} else {
    
 include('includes/header.inc');
 include_once('includes/FinancialReportLayout.inc');
 FinancialReportStyles();
 $FR = new financialperiods();
 
  echo '<p class="page_title_text">'
      . '<img src="'.$RootPath.'/css/'.$Theme.'/images/reports.png" title="' . _('By Project') .'" alt="" />' . _('Annual Profit and Loss By Project') . '</p>';
  echo '<form class="financial-report-form" autocomplete="off" action="'. htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8').'" method="post"><input autocomplete="false" name="hidden" type="text" style="display:none;"><div class="centre">';
  echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '"/>';
  
  echo '<table class="financial-report-table table-bordered"><tr><td colspan="2">Reporting Period</td></tr>';
  $FR->Get();
 echo $_SESSION['report']['project'];
 echo '<tr><td>Select Report Output</td><td>'
            . '<select name="output">'
            . '<option value="1">PDF</option>'
            . '<option value="2">HTML/EXCEL</option>'
            . '</select>'
            . '</td></tr>';
  echo '<tr><td colspan="2"><input type="submit" name="trailbalance" value="Print Report"/>'
  . '</td></tr></table>';
  echo '</div></form>';
     
include('includes/footer.inc');
    
}



function original(){
    global $db,$YearPeriod,$ProjectSelected,$reportnames; 
     $YearPeriod = $_POST['Financial_Periods'];
     $ProjectSelected = $_POST['DimensionTwo'];
   
    $projectName = isset($_SESSION['Dimesion_two'][$ProjectSelected]) ? $_SESSION['Dimesion_two'][$ProjectSelected] : $ProjectSelected;
    $headerName = $reportnames['Profit_loss'] . ': ' . $projectName;
    $PaperSize='A4';
    include('includes/PDFStarter.php');
      
    $Result=DB_query("Select min(B.`start_date`),max(B.End_date)
    from `financialperiods` B where B.periodno='".$_POST['Financial_Periods']."'",$db);
    $finacialdates = DB_fetch_row($Result);   
       
    $pdf->addInfo('Title',_('Financial Reports'));
    $pdf->addInfo('Subject',_('Accounts'));
    $pdf->addInfo('Creator',_('SmartERP'));
     
    $FontSize = 15;
    $PageNumber = 0;
    $line_height = 12;
        
    include('includes/PDFpandlheader.inc');
    
     $YPos = $firstrowpos;
     $Calc = new Calculator();
     $Calc->Reset();
  
     $FontSize = 11;
     $amount   = 0;
     $lastYear = 0;
     $ResultsX = DB_Profit_loss_Project();
     while($rowspl = DB_fetch_array($ResultsX)){
       $amount = $Calc->Get($rowspl); 
       $lastYear = $Calc->Get_lastyear($rowspl);
         
       switch ($rowspl['ReportStyle']) {
           case 0:
                $accdesc= ucfirst($rowspl['accdesc']);
                $FontSize=8;
               break;
           default:
                 $accdesc=$rowspl['accdesc'];
                 $FontSize=10;
               break;
       }
       
       if($rowspl['ReportStyle']==0 || 
               $rowspl['ReportStyle']==2 || 
               $rowspl['ReportStyle']==4 || 
               $rowspl['ReportStyle']==5){
         
         $Diplay    = ($amount==0)?'': number_format( abs($amount),0);   
         $DiplayOne = ($lastYear==0)?'': number_format( abs($lastYear),0); 
          
         if($rowspl['ReportStyle']==4 || $rowspl['ReportStyle']==2){
            $YPos -= $line_height ;
         }
         
         $LeftOvers = $pdf->addTextWrap(42,$YPos,250, $FontSize,$accdesc,'left');
         $LeftOvers = $pdf->addTextWrap(320,$YPos,100, $FontSize,$Diplay,'right');
         $LeftOvers = $pdf->addTextWrap(420,$YPos,100, $FontSize,$DiplayOne,'right');
         
        } else {
           $LeftOvers = $pdf->addTextWrap(42,$YPos,250, $FontSize,$accdesc,'left');
           $YPos -= $line_height ;
        }     
       
         $YPos -= $line_height ;
         if($YPos < ($lastrow+$line_height)){
            $pdf->line($Page_Width-$Right_Margin,$YPos,$Left_Margin,$YPos);
            include('includes/PDFpandlheader.inc');
            $YPos=$firstrowpos;
         }
     }
                         
   $pdf->OutputD($_SESSION['DatabaseName'] . '_' ._('ProjectIncomeStatement_Year'). '_' . date('Y-m-d').'.pdf');
   $pdf->__destruct();
    }

    
function originalhtml(){
    global $db,$YearPeriod,$ProjectSelected; 
     $YearPeriod = $_POST['Financial_Periods'];
     $ProjectSelected = $_POST['DimensionTwo'];
   
    $projectName = isset($_SESSION['Dimesion_two'][$ProjectSelected]) ? $_SESSION['Dimesion_two'][$ProjectSelected] : $ProjectSelected;
    $headerName = 'Income Statement for Project '.$projectName;
    $Result=DB_query("Select min(B.`start_date`),max(B.End_date) from `financialperiods` B where B.periodno='".$_POST['Financial_Periods']."'",$db);
    $finacialdates = DB_fetch_row($Result);  
    
       include('includes/header.inc');
 include_once('includes/FinancialReportLayout.inc');
 FinancialReportStyles();
 
    echo '<Div class="centre">'.$headerName.'</DIV>'
       . '<Div class="centre">'._('FROM: ').ConvertSQLDate($finacialdates[0]) ._(' TO: ').ConvertSQLDate($finacialdates[1]) .'</DIV>'
       . '<div class="container"><table class="financial-report-table table table-striped table-bordered" id="GL"><tr>'
       . '<th>Code</th><th>ACCOUNT</th><th>Current Year</th><th>Last Year</th></tr><tr>'
       . '<td></td><td></td><td class="number">AMOUNT</td><td class="number">AMOUNT</td></tr>';
     
     $Calc = new Calculator();
     $Calc->Reset();
    
     $amount = 0; $lastYear = 0;
     $ResultsX = DB_Profit_loss_Project();
     while($rowspl = DB_fetch_array($ResultsX)){
       $amount = $Calc->Get($rowspl); 
       $lastYear = $Calc->Get_lastyear($rowspl);
         
       switch ($rowspl['ReportStyle']) {
           case 0:
                $accdesc = ucfirst($rowspl['accdesc']);
               break;
           default:
                 $accdesc = ucwords($rowspl['accdesc']);
               break;
       }
       
      $ReportNo= $rowspl['ReportCode'];
       
       if($rowspl['ReportStyle']==0 ||   $rowspl['ReportStyle']==2 ||  $rowspl['ReportStyle']==4 ){
           $Diplay    = ($amount==0)?'': number_format(abs($amount),0);   
           $DiplayOne = ($lastYear==0)?'': number_format(abs($lastYear),0); 
       
           echo '<tr><td>'.$ReportNo.'</td><td>'. $accdesc .'</td><td class="number">'.$Diplay.'</td><td class="number">'.$DiplayOne.'</td></tr>';
         } else {
            echo '<tr><td colspan="4">'. $accdesc .'</td></tr>';
         }     
     }
     
    echo '</table>';
    echo '<input type="button" onclick="tableToExcel(\'GL\',\'P$L\')" value="Export to Excel"></div>';

   include('includes/footer.inc');   
}

    
?>
