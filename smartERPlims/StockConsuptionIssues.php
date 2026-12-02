<?php
include('includes/session.inc');
include('includes/CurrenciesArray.php'); // To get the currency name from the currency code.
include('includes/CountriesArray.php');
include('includes/SQL_CommonFunctions.inc');
include('includes/PostStockCost.inc');  
include('transactions/ClassStockIssues.inc');
include('transactions/stockbalance.inc');   
$Title = _('Stock Issues');
include('includes/header.inc');
 $POSclass = new Requsets();
 
 if(isset($_GET['new'])){
    $POSclass->neworder();
 }
 
 if(!isset($_SESSION['units'])){
    $ResultIndex=DB_query("select code, descrip from unit",$db);
     while($row = DB_fetch_array($ResultIndex)){
        $code = trim($row['code']);
        $_SESSION['units'][$code]=$row;
    }
}
 
 if(!isset($_POST['date'])){ 
    unset($_SESSION['stockmaster']) ;
    $ResultIndex = DB_query('Select NOW() as date ',$db);
    $rowdate = DB_fetch_row($ResultIndex);
    $_POST['date'] = ConvertSQLDate($rowdate[0]); 
    $POSclass->neworder();
}
    

     $SQL = "SELECT itemcode,barcode,descrip
     from stockmaster where isstock_2=1  order by descrip";
    $ResultIndex=DB_query($SQL,$db);
    while($row = DB_fetch_array($ResultIndex)){
        $code = trim($row['itemcode']);
        $_SESSION['stockmaster'][$code]=$row;
    }

   
 if(!isset($_SESSION['Stores'])){
    $REsults=DB_query('SELECT `code`,`Storename` FROM `stores`', $db);
    $x=0;
    while($row= DB_fetch_array($REsults)){
        $_SESSION['Stores'][$x]=$row;
        $x++;
    }
}   

 if(isset($_POST['remove'])){
   $POSclass->RemoveOrder($_POST['stockitemcode']);
 }
 
 if(isset($_POST['submit'])){
     
     if($_POST['submit']=='Save Item Request'){
        If($_SESSION['SINGLEUSER']=='Singleuser'){
            include('transactions/postStockIssues.inc');  
            DB_query("UPDATE `salesheader` SET `status` = 2 where documentno='".$_POST['documentno']."'", $db);
            include('transactions/SaveStockIssues.inc'); 
             unset($_POST);
         }else{
            include('transactions/requstStockIssues.inc'); 
            unset($_POST);
        }
         $POSclass->neworder();
     } 
     
     if($_POST['submit']=='Delete Order'){
         DeletePOS($_SESSION['CompleteDocument']);
         unset($_SESSION['CompleteDocument']);
     }
     
 }elseif(isset($_POST['refresh']) or !isset($_POST['submit'])){
 
$pge = htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8');
echo '<div class="container-fluid stock-issues-page">';
echo '<form autocomplete="off" action="'. htmlspecialchars($_SERVER['PHP_SELF'],ENT_QUOTES,'UTF-8') .'" method="post" id="salesform" class="stock-issues-form">';
echo '<input type="hidden" name="FormID" value="'. $_SESSION['FormID'] .'" />';

?>

<style>
.stock-issues-page {
    width: 100%;
    padding: 12px 15px;
    text-align: left;
}
.stock-issues-form {
    width: 100%;
    margin: 0;
}
.stock-issues-layout {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(320px, 1fr);
    align-items: start;
    gap: 18px;
    width: 100%;
}
.stock-issues-main,
.stock-issues-sidebar {
    min-width: 0;
    align-self: start;
}
.stock-issues-grid-wrap {
    width: 100%;
    overflow-x: auto;
    overflow-y: visible;
}
.stock-issues-grid {
    width: 100%;
    min-width: 1050px;
    margin: 0;
}
.stock-issues-sidebar table {
    width: 100%;
    margin-bottom: 18px;
}
.stock-issues-sidebar input,
.stock-issues-sidebar select {
    max-width: 100%;
}
.stock-issues-sidebar .posfinder {
    max-height: 420px;
    overflow: auto;
}
.stock-issues-sidebar #myStockTable {
    width: 100%;
}
.serial-badge {
    display: inline-block;
    padding: 2px 8px;
    font-size: 11px;
    font-weight: 700;
    font-family: Consolas, 'Courier New', monospace;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
    border-radius: 4px;
    white-space: nowrap;
}
.serial-na {
    color: #999;
    font-size: 11px;
}
@media (max-width: 1100px) {
    .stock-issues-layout {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
<div class="stock-issues-layout">
    <div class="stock-issues-main">
        <?php DisplayPOS($POSclass); ?>
    </div>
    <div class="stock-issues-sidebar">
        <?php Entry(); ?>
        <?php getstocklist(); ?>
    </div>
</div>

<?php
echo '</form></div>';
 }
 
 
include('includes/footer.inc');

function getstocklist(){
   
      $return= '<div><div class="table"><label>ENTER BARCODE<input type="text" tabindex="1" class="myInput" id="myStockInput" onkeyup="myStockFunction()"  autofocus="autofocus" placeholder="Search for barcode.." ></label>
               <div class="posfinder"><table id="myStockTable" class="table-bordered stockfind"><tr><th>BARCODE</th><th>INVENTORY NAME</th></tr>';
       
    foreach ($_SESSION['stockmaster'] as $key => $row){
    $return .= sprintf('<tr onclick="posInventory(\'%s\',\'%s\',\'%s\');"><td>%s</td><td>%s</td></tr>',
            trim($row['itemcode']),trim($row['barcode']),
            trim($row['descrip']),trim($row['barcode']),
            trim($row['descrip'])) ;
    }
   $return .= '</table></div></div></div>';
           
   echo $return;
}

Function Entry(){
      Global $db;
      
      $batchOptions = '';
      $selectedItem = $_POST['stockitemcode'];
      $requireserial = 0;
      
      if (!empty($selectedItem)) {
          $rs = DB_query("SELECT requireserial FROM stockmaster WHERE itemcode='" . trim($selectedItem) . "'", $db);
          if ($r = DB_fetch_row($rs)) {
              $requireserial = (int)$r[0];
          }
          
          $sql = "SELECT rowid, GRN, expiry_date, batch_reference, serial,
                         (StockIn - IFNULL(StockOut,0)) AS StockBalance, cost
                  FROM `stockregister`
                  WHERE itemcode = '" . trim($selectedItem) . "'
                    AND (StockIn - IFNULL(StockOut,0)) > 0
                  ORDER BY COALESCE(expiry_date, '2099-12-31') ASC, rowid ASC";
          $batchResult = DB_query($sql, $db);
          
          if ($requireserial) {
              $batchOptions = '<option value="">Select Serial Number</option>';
          } else {
              $batchOptions = '<option value="">Auto (FEFO)</option>';
          }
          while ($batchRow = DB_fetch_array($batchResult)) {
              $expiryDisplay = !empty($batchRow['expiry_date']) 
                  ? date('d/m/Y', strtotime($batchRow['expiry_date'])) 
                  : 'No expiry';
              $serialLabel = !empty($batchRow['serial']) ? ' | SN: ' . $batchRow['serial'] : '';
              $batchLabel = $batchRow['GRN'] . ' | ' . $expiryDisplay . ' | Qty: ' . $batchRow['StockBalance'] . $serialLabel;
              $batchOptions .= '<option value="' . $batchRow['rowid'] . '">' . $batchLabel . '</option>';
          }
      }
      
      $qtyReadonly = $requireserial ? ' readonly="readonly"' : '';
      $qtyValue = $requireserial ? '1' : $_POST['qty'];
    
      echo '<table class="table-bordered"><caption>Entry Window</caption><tr><td>'
    . '<input type="hidden" id="stockitemcode" name="stockitemcode" value="'.$_POST['stockitemcode'].'"/></td></tr>'
    . '<input type="hidden" name="requireserial" value="' . $requireserial . '"/>'
    . '<tr><td>Barcode</td><td><input class="col-sm-push-3" type="text" id="barcode" readonly="readonly" name="barcode" value="'.$_POST['barcode'].'"/></td></tr>'
    . '<tr><td>Item Description</td><td><input class="col-sm-push-3"  type="text" id="stockname" readonly="readonly" name="stockname" size="20" value="'.$_POST['stockname'].'"/></td></tr>'
    . '<tr><td>No of units</td><td><input class="number col-sm-push-3" tabindex="2" type="text" maxlength="6" size="10" id="qty" name="qty" required="required" value="' . $qtyValue . '"' . $qtyReadonly . '/></td></tr>'
    . '<tr><td>Batch/Expiry</td><td><select id="batchrowid" name="batchrowid">' . $batchOptions . '</select></td></tr>'
    . '<tr><td>Units Measure In</td><td><select id="packid" name="units">';
              
    foreach ($_SESSION['units'] as $key => $value) {
           $code = trim($value['code']); $selunit =(($_POST['units']==$code)?'selected="selected"':'');
           echo '<option value="'.$code.'" '.$selunit.'>'.$value['descrip'].'</option>';
    }
               
    echo '</select></td></tr>'
         . '<tr><td><input type="submit" name="refresh" value="Add/Update Record" class="btn-info" /></td>'
        . '<td><input type="submit" name="remove" value="Remove Record" class="btn-danger"/></td></tr>'
        . '</table>';
        
}

function DisplayPOS($POSclass){
 global $db;
     
 $_POST['documentno'] = GetTempNextNo(40);
  
 $POSclass->Getitems($_POST['stockitemcode'], $_POST['qty'],$_POST['units'],0,$_POST['batchrowid']);
echo '<table class="table-bordered table-condensed">';
echo '<tr><td>Date</td><td><input tabindex="1" type="text" class="date" alt="'.$_SESSION['DefaultDateFormat'].'" name="date" size="11" maxlength="10" readonly="readonly" value="' .$_POST['date']. '" onchange="isDate(this, this.value, '."'".$_SESSION['DefaultDateFormat']."'".')"/></td>';
echo '<td>Document No</td>'
   . '<td><input tabindex="4" type="text" name="documentno" value="'.$_POST['documentno'].'"  size="5" readonly="readonly"/></td>'
   . '</tr>';

echo '<tr><td>Employee ID</td>'
    . '<td><input tabindex="4" type="text" name="CustomerID" id="EmployeeID" value="'.$_POST['CustomerID'].'"  size="5" readonly="readonly"  required="required" />'
    . '<input type="button" id="searchemployee" value="Search Employee"/></td>'
    . '<td>Employee Name</td>'
    . '<td colspan="3"><input tabindex="5" type="text" name="CustomerName" id="EmployeeName" value="'.$_POST['CustomerName'].'"  size="20"  required="required" /></td></tr>'
   . '</table>';


    echo '<div class="stock-issues-grid-wrap"><table class="table table-bordered table-condensed stock-issues-grid">'
        . '<thead><tr>'
        . '<th><label>Item code</label></th>'
        . '<th><label>Barcode</label></th>'
        . '<th><label>Description</label></th>'
        . '<th><label>Serial No</label></th>'
        . '<th><label>No Units</label></th>'
        . '<th><label>STORE/TANK</label></th>'
        . '<th><label>BALANCE</label></th>'
        . '<th><label>Unit Descrip</label></th>'
        . '<th><label>Unit Cost</label></th>'
        . '<th><label>Net Amount</label></th>'
        . '<th><label>VAT Amount</label></th>'
        . '<th><label>Total Cost</label></th>'
        . '</tr>'
        . '</thead>';
     
     
  echo $_SESSION['htmltable'];
        
  echo '</table></div><table><tr><td>
	<input type="submit" name="refresh" value="'. _('Re-Calculate').'" /></td><td>
 	<input type="'.$_SESSION['hideOrShow'].'" name="submit" value="'._('Save Item Request').'" /></td>
        </table>';  
}
 
Function DeletePOS($DOC){
    global $db;
    
    DB_query("Delete from `salesline` where documentno='".$DOC."' and `documenttype`='40'", $db);
    DB_query("delete from `salesheader` where documentno='".$DOC."' and `documenttype`='40'", $db);
    prnMsg('Order :'.$DOC.' has been Deleted.');
    unset($_POST);
}

 