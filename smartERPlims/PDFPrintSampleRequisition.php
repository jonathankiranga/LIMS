<?php 

include('includes/session.inc');
include('includes/CurrenciesArray.php'); // To get the currency name from the currency code.
$Title = _('Print Picking List');

if(isset($_GET['No'])){
    
$SQL="select 
       `salesheader`.`documentno` 
      ,`salesheader`.`docdate`
      ,`salesheader`.`customercode`
      ,`salesheader`.`customername`
      ,`salesheader`.`currencycode`
      ,`salesheader`.`salespersoncode`
      ,`salesheader`.`status`
      ,`salesheader`.`userid`
      ,`salesrepsinfo`.`salesman`
      ,`salesrepsinfo`.`phone`
      ,`debtors`.email
      ,`debtors`.city
      ,`debtors`.postcode
      ,`debtors`.country
      ,`debtors`.phone
      ,`debtors`.contact
      from `salesheader` 
      join `debtors` on `salesheader`.`customercode`=`debtors`.`itemcode`
      join `SalesLine` on `SalesLine`.`documentno`=`SalesLine`.`documentno`
      left join `salesrepsinfo` on `salesrepsinfo`.`code`=`salesheader`.`salespersoncode`
      where `salesheader`.`documentno`='".$_GET['No']."'";
    $Result=DB_query($SQL,$db);
    $myrow=DB_fetch_row($Result);
        
     $PaperSize='A4';
    include('includes/PDFStarter.php');
    $headerName ="Sample Gate Pass";
    $pdf->addInfo('Title',_('STOCK ISSUE NOTE'));
    $pdf->addInfo('Subject',_('STOCK ISSUE NOTE'));
    $pdf->addInfo('Creator',_('SmartERP'));
    $FontSize = 12;
    $PageNumber = 0;
    $line_height = 12;
        
     include('includes/PDFSampleheader.inc');
     
     $SQL=Sprintf("SELECT 
        stockmaster.barcode ,
        salesheader.docdate ,
        salesline.description ,
        salesline.Quantity ,
        salesline.UOM,
        salesline.UnitPrice as Sp ,
        salesline.unitofmeasure as UOMDesc,
        salesline.documentno,
        salesheader.customercode ,
        salesheader.documenttype 
        FROM `salesheader` 
        join SalesLine on salesheader.documentno=salesline.documentno and salesheader.documenttype=salesline.documenttype  
        join stockmaster on stockmaster.itemcode=salesline.code 
        where salesline.documentno='%s' ",$_GET['No']);
     
     $FontSize = 10;
     $YPos = $firstrowpos-20;
      
     $Results=DB_query($SQL,$db);
     while($rows = DB_fetch_array($Results)){
          $LeftOvers = $pdf->addTextWrap(42, $YPos,100, $FontSize, $rows['barcode'],'left');
          $LeftOvers = $pdf->addTextWrap(145, $YPos,250, $FontSize, $rows['description'],'left');
          $LeftOvers = $pdf->addTextWrap(362, $YPos, 85, $FontSize, $rows['UOMDesc'],'right');
          $LeftOvers = $pdf->addTextWrap(420, $YPos, 85, $FontSize, number_format(abs($rows['Quantity']),0),'right');
               
         $YPos -= $line_height * 2;
         if($YPos < $Bottom_Margin+100){
             $PageNumber++;
             include('includes/PDFSampleheader.inc');
              $YPos = $firstrowpos;
         }
                
     }
     
     $YPos = $Bottom_Margin+250;
     $LeftOvers = $pdf->addTextWrap(40,$YPos,150, $FontSize,_('ID No:'),'left');
     $LeftOvers = $pdf->addTextWrap(245,$YPos,150, $FontSize,_('Mobile:'),'left');
     $LeftOvers = $pdf->line($Page_Width-$Right_Margin,$YPos- $line_height,$Left_Margin,$YPos- $line_height);
     $YPos = $Bottom_Margin+180;
     $LeftOvers = $pdf->addTextWrap(40,$YPos - $line_height,100, $FontSize,_('Received By:'),'left');
     $LeftOvers = $pdf->addTextWrap(245,$YPos - $line_height,100, $FontSize,_('Sign:'),'left');
          
            
    $pdf->OutputD($_SESSION['DatabaseName'] . '_Sample_' . $_GET['No'] . '_' . date('Y-m-d').'.pdf');
    $pdf->__destruct();
    
}else{

include('includes/header.inc');

echo '<p class="page_title_text">'
. '<img src="'.$RootPath.'/css/'.$Theme.'/images/maintenance.png" title="' . _('Search') . '" alt="" />' . ' ' . $Title . '</p>';

echo '<form autocomplete="off"action="'.htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8').'" method="post"><input autocomplete="false" name="hidden" type="text" style="display:none;">';
echo '<div>';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';


$SQL="SELECT 
      `salesheader`.`documentno`
      ,`salesheader`.`docdate`
      ,`salesheader`.`oderdate`
      ,`salesheader`.`duedate`
      ,`salesheader`.`customercode`
      ,`salesheader`.`customername`
      ,`salesheader`.`currencycode`
      ,`salesheader`.`salespersoncode`
      ,`salesheader`.`status`
      ,`salesheader`.`userid` 
      from `salesheader`
      join `SalesLine` on `salesheader`.documentno=salesline.`documentno` 
      where `salesheader`.`documenttype`='15' and `salesheader`.`status`=2
      order by `salesheader`.`docdate` desc limit 50";
    $Result=DB_query($SQL,$db);
       
    Echo '<table class="table table-bordered"><tr>'
             . '<th>Sample <br />No</th>'
             . '<th>LOADING</th>'
             . '<th>Customer <br />ID</th>'
             . '<th>Customer<br /> Name</th>'
             . '<th>Date</th>'
             . '<th>Authorisation<br /> Status</th>'
             . '<th>Created<br /> By</th>'
            . '</tr>';
  while($row=DB_fetch_array($Result)){
    echo '<tr>';
    echo sprintf('<td><a href="%s?No=%s">Print :%s</a></td>',htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8'),
            $row['documentno'],$row['documentno']);
    echo sprintf('<td><a href="%s?ref=%s">Print Loading :%s</a></td>',
        'SalesLoading.php',$row['documentno'],$row['documentno']);
    echo sprintf('<td>%s</td>',$row['customercode']);
    echo sprintf('<td>%s</td>',$row['customername']);
    echo sprintf('<td>%s</td>', ConvertSQLDate($row['docdate']));
    echo sprintf('<td>%s</td>',$row['status']==2?'Approved':'');
    echo sprintf('<td>%s</td>',$row['userid']);
    echo '</tr>';
  }
        
    echo '</table><br />';
echo '</div></form>';

include('includes/footer.inc');

}   


?>
