<?php
include_once('includes/CRMChatterIntegration.inc');

$_SESSION['DocumentNo']=$_POST['documentno'] ;

$makebarcode=new makebarcode();

if($_SESSION['DocumentPosted']==true){
    prnMsg('You cannot repost this invoice','warn');
}else{
       
    $ResultIndex = DB_query('Select NOW() as date ',$db);
    $rowdate = DB_fetch_row($ResultIndex);
    $_POST['posingdate'] = ConvertSQLDate($rowdate[0]);
    
    $sqldebtors=DB_query("SELECT itemcode,creditlimit,customer,phone,
    email,city,country,curr_cod,customerposting,salesman,VATinclusive
    FROM debtors join postinggroups on code=customerposting 
    where itemcode='".$_POST['CustomerID']."'", $db);
    
    $debtorsrow      = DB_fetch_row($sqldebtors);
    $customerposting = $debtorsrow[8];
    $salesrep        = $debtorsrow[9];
    $VATinclusive    = $debtorsrow[10]?? 0;
    $PeriodNo        = GetPeriod($_POST['date'],$db,true);
    $TransBuffer     = DB_Txn_Begin($db);
    $journal         = GetNextTransNo(0,$db);
    if(($_SESSION['ManualNumber']==0)){
         $INVOICENO= GetNextTransNo(10,$db);
    }else{
        $INVOICENO = $_POST['manualdocumentno'];
    }
    $sql = array();
    // determine external document number to store (prefer quotationno from form, else original document)
    if (isset($_POST['quotationno']) && trim($_POST['quotationno']) !== ''){
        $external_doc = $db->real_escape_string(trim($_POST['quotationno']));
    } else {
        $external_doc = $_SESSION['DocumentNo'];
    }
    
    $sql[] ="insert into `salesheader` 
      (documenttype
      ,documentno
      ,docdate
       ".(Is_date($_POST['Salesoderdate'])?',oderdate':'')."
       ".(Is_date($_POST['datedue'])?',duedate':'')."
      ,postingdate
      ,customercode
      ,customername
      ,yourreference
      ,externaldocumentno
      ,postinggroup
      ,currencycode
      ,salespersoncode
      ,printed
      ,released
      ,status
      ,userid
      ,period
      ,vatinclusive
      ,journal
      ,packagescharge
      ,picture) 
      (select 10
      ,'".$INVOICENO."'
      ,'".FormatDateForSQL($_POST['date'])."'
       ".(Is_date($_POST['Salesoderdate'])?",'".FormatDateForSQL($_POST['Salesoderdate'])."'":'')."
       ".(Is_date($_POST['datedue'])?",'".FormatDateForSQL($_POST['datedue'])."'":'') ."
       ,'".FormatDateForSQL($_POST['posingdate'])."'
       ,'".$_POST['CustomerID']."'
       ,'".$_POST['CustomerName']."'
    ,'".$_POST['reference']."'
    ,'".$external_doc."'
    ,'".$customerposting."'
      ,'".$_POST['currencycode']."'
      ,'".$_POST['salespersoncode']."'
      ,0
      ,0
      ,1
      ,'".$_SESSION['UserID']."'
      ,'".$PeriodNo."'
      ,'".$VATinclusive ."'
      ,'".$journal ."'
      ,'0'
      ,picture
      from `salesheader` 
      where documentno='".$_SESSION['DocumentNo']."') ";

$bank1 = trim($_POST['Bank_Code'] ?? '');
$bank2 = trim($_POST['Bank_Code2'] ?? '');
if ($bank2 !== '' && $bank2 === $bank1) {
    $bank2 = '';
}
$sql[] = "UPDATE salesheader SET locationcode='" . $db->real_escape_string($bank1) . "', "
        . "externaldocumentno='" . $db->real_escape_string($bank2) . "' "
        . "WHERE documenttype='10' AND documentno='" . $db->real_escape_string($INVOICENO) . "'";
   
/* Lines come from the verified frozen payload, never from session state or a
       fresh read of the order. Every value written below comes from that
       payload so nothing can shift between rendering and posting. */
    $invoiceUnpriced = array();
    foreach ($invoiceLines as $key => $row) {

        /* Nothing to bill: no price was entered, so the line is left off. */
        if (!isset($row['salesprice']) || (float)$row['salesprice'] <= 0
            || !isset($row['grossamount']) || (float)$row['grossamount'] <= 0) {
            $invoiceUnpriced[] = trim($row['code']) . ' (' . trim($row['description']) . ')';
            continue;
        }
        {
            $linepackage = (float)$row['linepackage'];
            $Shipping = (float)$row['Shipping'];
            $netamount = (float)$row['netamount'];
            $vatamount = (float)$row['vatamount'];
            $grossamount = (float)$row['grossamount'];
            $totalemptycost = (float)$row['totalemptycost'];
            $salesprice = (float)$row['salesprice'];
            $qty = (float)$row['qty'];
            $unitofmeasure = $db->real_escape_string($row['unitofmeasure']);
            $code = $db->real_escape_string($row['code']);
            $description = $db->real_escape_string($row['description']);
            $locationcode = $db->real_escape_string($row['locationcode']);
            $containercode = $db->real_escape_string($row['containercode']);
            $partperunit = (float)$row['partperunit'];
            $vatrate = (float)$row['vatrate'];
            $PriceInPricelist = (float)$row['PriceInPricelist'];
            $totalchargedcontainers = (float)$row['totalchargedcontainers'];

            /* Discount to persist: the payload value was already updated with
               the POST override when the frozen rows were rebuilt. */
            $ld_sql = sprintf('%F', (float)$row['linediscountpercent']);

            $sample_sql = "'" . $db->real_escape_string($row['sampleid']) . "'";
            $tat_sql = (string)(int)$row['TAT'];

            /* Persist the tax basis the amounts were calculated with, taken
               from the signed payload, not the debtor row read a moment ago. */
            $rowInclusive = isset($row['inclusive']) ? (int)((bool)$row['inclusive']) : (int)((bool)$VATinclusive);

            $sql[] = sprintf(
                "INSERT INTO `salesline``
                   (documenttype,docdate,documentno,code,description,unitofmeasure,Quantity,UnitPrice,
                    vatamount,invoiceamount,vatrate,inclusive,locationcode,partperunit,LineDiscountPercent,
                    shipping,packagescharge,PriceInPricelist,totalchargedcontainers,containercode,sampleID,TAT)
                 VALUES
                   (10,'%s','%s','%s','%s','%s',%F,
                    %F,%F,%F,%F,%d,'%s',%F,%s,
                    %F,%F,%F,%F,'%s',%s,%s)",
                FormatDateForSQL($_POST['date']),
                $INVOICENO,
                $code,
                $description,
                $unitofmeasure,
                $qty,
                $salesprice,
                $vatamount,
                $grossamount,
                $vatrate,
                (int)((bool)$rowInclusive),
                $locationcode,
                $partperunit,
                $ld_sql,
                $Shipping,
                $linepackage,
                $PriceInPricelist,
                $totalchargedcontainers,
                $containercode,
                $sample_sql,
                $tat_sql
            );
        }
    }

    $sql[]=PostGL($PeriodNo,$journal,$INVOICENO);
    $sql[]=PostDebtors($PeriodNo,$journal,$INVOICENO);
    $sql[]=VATPostGL($PeriodNo,$journal,$INVOICENO);
    $sql[]=COGSPostGL($PeriodNo,$journal,$INVOICENO);
    $sql[]=CustomerStatemet($journal,$INVOICENO);
    
    $checkResult = DB_query("SELECT COUNT(*) FROM `salesline`` sl
        JOIN stockmaster sm ON sl.code = sm.itemcode
        JOIN inventorypostinggroup ipg ON ipg.code = sm.postinggroup
        WHERE sl.documentno = '".$_SESSION['DocumentNo']."'
        AND (ipg.CostOfSales IS NULL OR ipg.balancesheet IS NULL)", $db);
    $badCount = DB_fetch_row($checkResult);
    if ($badCount[0] > 0) {
        prnMsg('Cannot post the invoice. ' . $badCount[0] . ' item(s) have inventory posting groups with missing Cost of Sales or Balance Sheet accounts. Update them in Inventory Posting Groups before posting.', 'error');
        DB_Txn_Rollback($db);
        return;
    }
    
    $stmtIdx = 0;
    $stmtCount = count($sql);
    foreach ($sql as $value) {
        $stmtIdx++;
        $ResultIndex=DB_query($value,$db);
        if (DB_error_no($db) > 0) {
            break;
        }
    }


    if(DB_error_no($db)>0){
        $postErrNo = DB_error_no($db);
        $postErrMsg = function_exists('DB_error_msg') ? DB_error_msg($db) : $db->error;
        DB_Txn_Rollback($db);
        prnMsg('There was an Error Posting the invoice (statement ' . $stmtIdx . ' of ' . $stmtCount . ', DB ' . $postErrNo . '): ' . $postErrMsg . ' [doc ' . ($_POST['documentno'] ?? '?') . ']', 'error');
        @file_put_contents(dirname(__DIR__) . '/quotes/invoice_post_errors.log',
            '[' . date('Y-m-d H:i:s') . '] doc=' . ($_POST['documentno'] ?? '?')
            . ' stmt=' . $stmtIdx . '/' . $stmtCount
            . ' errno=' . $postErrNo . ' error=' . $postErrMsg . PHP_EOL, FILE_APPEND);
     }else{
        DB_query("Update `salesheader` set released=2 where documentno='".$_SESSION['DocumentNo']."'",$db);
        DB_Txn_Commit($db);

        $invoiceCodeEsc = DB_escape_string($INVOICENO);
        $invoiceHeaderResult = DB_query("SELECT entryno, customercode FROM salesheader WHERE documenttype=10 AND documentno='" . $invoiceCodeEsc . "' LIMIT 1", $db);
        $invoiceHeaderRow = DB_fetch_array($invoiceHeaderResult);
        if ($invoiceHeaderRow) {
            ERPCRMChatterPublishEvent(
                $db,
                'accounting:invoice:' . $invoiceHeaderRow['entryno'] . ':posted',
                'invoice_posted',
                $invoiceHeaderRow['customercode'],
                'sales_invoice',
                (string)$invoiceHeaderRow['entryno'],
                $INVOICENO,
                'Sales invoice ' . $INVOICENO . ' was posted to the General Ledger.',
                array('entryno' => (string)$invoiceHeaderRow['entryno'], 'document_type' => 10, 'posted_by' => ($_SESSION['UserID'] ?? ''))
            );
        }

        $etimsResult = etimsSubmitInvoice(10, $INVOICENO);
         
         prnMsg('This Sale has successfully been posted in the General Ledger');
         if ($etimsResult['success']) {
             prnMsg('eTIMS submission completed: ' . $etimsResult['message'], 'success');
             
                 $etimsSQL = "SELECT kra_invoice_no, cu_invoice_no, control_unit_id, kra_pin, invoice_signature, qr_code_text, verification_url, etims_issue_datetime, etims_status, etims_message
                 FROM etims_invoice
                 WHERE documenttype='10' AND documentno='".$INVOICENO."'";
                $etimsResult = DB_query($etimsSQL, $db);
                $etimsRow = DB_fetch_array($etimsResult);
                $etims = is_array($etimsRow) ? $etimsRow : array();
                //$qr_code_text,$kra_invoice_no
                $makebarcode->MakeQrcode($etims["qr_code_text"],$INVOICENO);

         } elseif (!empty($etimsResult['skipped'])) {
             prnMsg('eTIMS submission skipped: ' . $etimsResult['message'], 'warn');
         } else {
             prnMsg('Invoice posted, but eTIMS submission failed: ' . $etimsResult['message'], 'warn');
         }
   
         echo sprintf('<p class="page_title_text"><a id="'.$INVOICENO.'" href="%s?No=%s" >
         <img src="'.$RootPath.'/css/'.$Theme.'/images/pdf.png" title="' . _('Print Invoice') . '" alt="" />%s</a></p>',
        'PDFPrintSalesInvoice.php',$INVOICENO, _('Print Invoice ').$INVOICENO);
    
        echo sprintf('<script type="text/javascript">ForcePDFPrint(\'%s\');</script>',$INVOICENO);
        
         
$_SESSION['DocumentPosted']=true;
         unset($_SESSION['DocumentNo']);
         unset($_POST);

        /* Tell the user, without shifting the page, which lines were left off
           for want of a price. */
        if (!empty($invoiceUnpriced)) {
            if (function_exists('invoiceFloatNotice')) {
                $msgs = array();
                foreach ($invoiceUnpriced as $u) {
                    $msgs[] = sprintf(
                        _('Item %s was not invoiced: no price was entered. Reopen the order to add it.'),
                        $u
                    );
                }
                invoiceFloatNotice($msgs, 'warn');
            }
        }
    }
    
}

function PostDebtors($period,$journal,$doc){
   $SQL= sprintf("Insert into debtorsledger
       (date
      ,details
      ,flag
      ,invref
      ,acctfolio
      ,amount
      ,pamount
      ,curr_cod
      ,i_n_t
      ,journal
      ,typ
      ,vatamt
      ,systypes_1
      ,ledger
      ,period)
  (SELECT 
      salesheader.docdate
      ,rtrim(salesline.description)  as narration,'I'
      ,salesheader.documentno
      ,salesheader.customercode
      ,SUM(salesline.invoiceamount) as Value
      ,0.00
      ,salesheader.currencycode
      ,'I'
      ,'%s'
      ,'r'
      ,SUM(salesline.vatamount) as VAT
      ,salesheader.documenttype
      ,salesheader.postinggroup
      ,'%s'
  FROM `salesheader`` join `salesline` 
        on salesheader.documentno=salesline.documentno 
        and salesheader.documenttype=salesline.documenttype 
        where salesheader.documentno='%s' 
        group by
       salesheader.documenttype
      ,salesheader.documentno
      ,salesheader.docdate
      ,salesheader.customercode
      ,salesheader.externaldocumentno
      ,salesheader.postinggroup
      ,salesheader.currencycode
      ,salesline.Quantity
      ,salesline.description
      ,salesline.code)", $journal,$period,$doc);
   
   return $SQL;
}

function PostGL($period,$journal,$doc){
    $sql=SPRINTF("Insert into `generalledger`
      (journalno
      ,Docdate
      ,period
      ,DocumentNo
      ,DocumentType
      ,accountcode
      ,balaccountcode
      ,VATaccountcode
      ,amount
      ,VATamount
      ,currencycode
      ,ExchangeRate
      ,cutomercode
      ,narration
      ,dimension
      ,dimension2)
      (select
       '%s'
      ,salesheader.docdate
      ,'%s'
      ,salesheader.documentno
      ,salesheader.documenttype
      ,postinggroups.debtorsaccount
      ,inventorypostinggroup.defaultgl_sales
      ,inventorypostinggroup.defaultgl_vat
      ,salesline.invoiceamount
      ,IFNULL(salesline.vatamount,0) as vatamount
      ,salesheader.currencycode
      ,currencies.rate
      ,salesheader.customercode
      ,(rtrim(salesline.description))  as narration
      ,'".$_POST['DimensionOne']."' 
      ,'".$_POST['DimensionTwo']."'
      from `salesheader` join postinggroups on salesheader.postinggroup=postinggroups.code
      join `salesline` on salesline.documentno = salesheader.documentno 
      join stockmaster on salesline.code=stockmaster.itemcode
      join inventorypostinggroup on inventorypostinggroup.code=stockmaster.postinggroup
      join currencies on salesheader.currencycode=currencies.currabrev
      where salesheader.documentno='%s'
      AND inventorypostinggroup.defaultgl_sales IS NOT NULL
      AND inventorypostinggroup.defaultgl_vat IS NOT NULL
      )",$journal,$period,$doc);
    
    return $sql;
    
}

function VATPostGL($period,$journal,$doc){
    $sql=SPRINTF("Insert into `generalledger`
      (journalno
      ,Docdate
      ,period
      ,DocumentNo
      ,DocumentType
      ,accountcode
      ,balaccountcode
      ,VATaccountcode
      ,amount
      ,VATamount
      ,currencycode
      ,ExchangeRate
      ,cutomercode
      ,narration)
      (select
       '%s'
      ,salesheader.docdate
      ,'%s'
      ,salesheader.documentno
      ,salesheader.documenttype
      ,inventorypostinggroup.defaultgl_sales
      ,inventorypostinggroup.defaultgl_vat
      ,''
      ,salesline.vatamount
      ,0
      ,salesheader.currencycode
      ,currencies.rate
      ,salesheader.customercode
      ,(rtrim(salesline.description))  as narration
      from `salesheader` join postinggroups on salesheader.postinggroup=postinggroups.code
      join `salesline` on salesline.documentno = salesheader.documentno 
      join stockmaster on salesline.code=stockmaster.itemcode
      join inventorypostinggroup on inventorypostinggroup.code=stockmaster.postinggroup
      join currencies on salesheader.currencycode=currencies.currabrev
      where salesheader.documentno='%s'
      AND inventorypostinggroup.defaultgl_sales IS NOT NULL
      AND inventorypostinggroup.defaultgl_vat IS NOT NULL
      )",$journal,$period,$doc);
    
    return $sql;
    
}

Function CustomerStatemet($journal,$doc){
    $sql=sprintf("INSERT INTO `customerstatement`
           (Date
           ,Documentno
           ,Documenttype
           ,Accountno
           ,Grossamount
           ,JournalNo
           ,Dimension_One
           ,Dimension_Two
           ,Currency)
      (select
              salesheader.docdate
             ,salesheader.documentno
             ,salesheader.documenttype
             ,salesheader.customercode
             ,sum(salesline.invoiceamount)
             ,'%s'
             ,'".$_POST['DimensionOne']."'
             ,'".$_POST['DimensionTwo']."' 
             ,salesheader.currencycode    
             from `salesheader`
             join `salesline` 
          on salesline.documentno = salesheader.documentno 
           where salesheader.documentno='%s' 
           Group by 
             salesheader.docdate
             ,salesheader.documentno
             ,salesheader.documenttype
             ,salesheader.customercode
             ,salesheader.currencycode
             ) ",
            $journal,$doc);
    
    return $sql;
}

function COGSPostGL($period,$journal,$doc){
    $sql=SPRINTF("Insert into `generalledger`
      (journalno
      ,Docdate
      ,period
      ,DocumentNo
      ,DocumentType
      ,accountcode
      ,balaccountcode
      ,VATaccountcode
      ,amount
      ,VATamount
      ,currencycode
      ,ExchangeRate
      ,cutomercode
      ,narration
      ,dimension
      ,dimension2)
      (select
       '%s'
      ,salesheader.docdate
      ,'%s'
      ,salesheader.documentno
      ,salesheader.documenttype
      ,inventorypostinggroup.CostOfSales
      ,inventorypostinggroup.balancesheet
      ,''
      ,IFNULL(stockmaster.averagestock,0) * salesline.Quantity
      ,0
      ,salesheader.currencycode
      ,currencies.rate
      ,salesheader.customercode
      ,rtrim(salesline.description) as narration
      ,'".$_POST['DimensionOne']."'
      ,'".$_POST['DimensionTwo']."'
      from `salesheader` 
      join postinggroups on salesheader.postinggroup=postinggroups.code
      join `salesline` on salesline.documentno = salesheader.documentno
      join stockmaster on salesline.code=stockmaster.itemcode
      join inventorypostinggroup on inventorypostinggroup.code=stockmaster.postinggroup
      join currencies on salesheader.currencycode=currencies.currabrev
      where salesheader.documentno='%s'
      )",$journal,$period,$doc);

    return $sql;

}

?>
