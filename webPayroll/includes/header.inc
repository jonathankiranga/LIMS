<?php
     if (!isset($RootPath)){
		$RootPath = dirname(htmlspecialchars($_SERVER['PHP_SELF']));
		if ($RootPath == '/' OR $RootPath == "\\") {
			$RootPath = '';
		}
	}
       
     echo '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">';
     echo '<html xmlns="http://www.w3.org/1999/xhtml"> 
       <head><title>' . $Title . '</title> 
       <meta charset="utf-8"><meta http-equiv="X-UA-Compatible" content="IE=edge">
       <meta name="viewport" content="width=device-width, initial-scale=1"> 
       <link rel="shortcut icon" href="'. $RootPath.'/comerp.ico" /> 
       <link rel="icon" href="' . $RootPath.'/comerp.ico" /> 
       <link href="'.$RootPath.'/css/homepage.css" rel="stylesheet" type="text/css"/>
       <link href="'.$RootPath.'/Javascripts/bootstrap.min.css" rel="stylesheet" type="text/css" />
       <link href="'.$RootPath.'/css/bootstrap-responsive.min.css" rel="stylesheet" type="text/css" />';
           ?>
<style>
    body {
        font-family: 'Arial', sans-serif;
        background-color: #f9f9f9;
        color: #333;
    }

    .table-bordered {
        width: 100%;
        border-collapse: collapse;
        margin: 20px 0;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
    }

    .table-bordered th, .table-bordered td {
        border: 1px solid #e0e0e0;
        padding: 12px;
        text-align: left;
    }

    .table-bordered th {
        background-color: #4CAF50;
        color: white;
        font-weight: bold;
    }

    .table-bordered td {
        background-color: #fff;
    }

    .table-bordered tr:hover td {
        background-color: #f1f1f1;
    }

    label {
        font-weight: bold;
        display: block;
        margin-bottom: 5px;
    }

    input[type="text"], input[type="email"], select {
        width: 100%;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 5px;
        margin-bottom: 10px;
        transition: border 0.3s;
    }

    input[type="text"]:focus, input[type="email"]:focus, select:focus {
        border: 1px solid #4CAF50;
        outline: none;
    }

    .btn {
        background-color: #4CAF50;
        color: white;
        padding: 10px 15px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-size: 16px;
        transition: background-color 0.3s;
    }

    .btn:hover {
        background-color: #45a049;
    }

    .form-header {
        background-color: #4CAF50;
        color: white;
        padding: 15px;
        font-size: 24px;
        font-weight: bold;
        text-align: center;
        margin-bottom: 20px;
    }

/* Payroll-wide neutral action controls and visible Bootstrap Glyphicons */
.sp-btn,
.sp-btn-primary,.sp-btn-success,.sp-btn-danger,.sp-btn-warning,.sp-btn-secondary,.sp-btn-outline,
.btn,.btn-primary,.btn-success,.btn-danger,.btn-warning,.btn-info,.btn-secondary {
    background: transparent !important;
    background-image: none !important;
    color: #35485b !important;
    border: 1px solid #cbd4de !important;
    box-shadow: none !important;
    text-shadow: none !important;
}
.sp-btn:hover,.sp-btn-primary:hover,.sp-btn-success:hover,.sp-btn-danger:hover,.sp-btn-warning:hover,.sp-btn-secondary:hover,.sp-btn-outline:hover,
.btn:hover,.btn-primary:hover,.btn-success:hover,.btn-danger:hover,.btn-warning:hover,.btn-info:hover,.btn-secondary:hover {
    background: #edf2f7 !important;
    color: #173f63 !important;
    border-color: #9eafc1 !important;
    box-shadow: none !important;
    transform: none !important;
}
.sp-btn:focus,.btn:focus {outline:2px solid #8ba9c5 !important;outline-offset:2px;}
.sp-btn .glyphicon,.btn .glyphicon,
.sp-btn i[class*="fa-"],.btn i[class*="fa-"] {
    font-size: 23px !important;
    line-height: 1.1;
    vertical-align: middle;
}
.sp-btn-sm .glyphicon,.btn-sm .glyphicon,
.sp-btn-sm i[class*="fa-"],.btn-sm i[class*="fa-"] {font-size:22px !important;}
.sp-btn-sm,.btn-sm {min-width:40px;min-height:40px;padding:6px 9px;}
/* Render common legacy Font Awesome action classes using the loaded Glyphicon font. */
.sp-btn .fa-edit:before,.btn .fa-edit:before {content:"\\270f";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-pencil:before,.btn .fa-pencil:before {content:"\\270f";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-trash:before,.btn .fa-trash:before {content:"\\e020";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-times:before,.btn .fa-times:before {content:"\\e014";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-close:before,.btn .fa-close:before {content:"\\e014";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-save:before,.btn .fa-save:before {content:"\\e172";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-floppy-disk:before,.btn .fa-floppy-disk:before {content:"\\e172";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-check:before,.btn .fa-check:before {content:"\\e013";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-eye:before,.btn .fa-eye:before {content:"\\e105";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-arrow-left:before,.btn .fa-arrow-left:before {content:"\\e091";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-arrow-right:before,.btn .fa-arrow-right:before {content:"\\e092";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-refresh:before,.btn .fa-refresh:before,
.sp-btn .fa-sync:before,.btn .fa-sync:before,
.sp-btn .fa-sync-alt:before,.btn .fa-sync-alt:before {content:"\\e031";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-print:before,.btn .fa-print:before {content:"\\e045";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-plus:before,.btn .fa-plus:before {content:"\\002b";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-lock:before,.btn .fa-lock:before {content:"\\e033";font-family:"Glyphicons Halflings" !important;}


/* Additional Payroll action-to-Glyphicon mappings */
.sp-btn .fa-calculator:before,.btn .fa-calculator:before {content:"\\e032";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-calendar:before,.btn .fa-calendar:before,
.sp-btn .fa-calendar-alt:before,.btn .fa-calendar-alt:before,
.sp-btn .fa-calendar-plus:before,.btn .fa-calendar-plus:before,
.sp-btn .fa-calendar-check:before,.btn .fa-calendar-check:before {content:"\\e109";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-download:before,.btn .fa-download:before {content:"\\e025";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-upload:before,.btn .fa-upload:before {content:"\\e027";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-file-pdf:before,.btn .fa-file-pdf:before,
.sp-btn .fa-file-excel:before,.btn .fa-file-excel:before,
.sp-btn .fa-file-invoice:before,.btn .fa-file-invoice:before,
.sp-btn .fa-file-csv:before,.btn .fa-file-csv:before {content:"\\e022";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-envelope:before,.btn .fa-envelope:before {content:"\\2709";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-user:before,.btn .fa-user:before,
.sp-btn .fa-user-plus:before,.btn .fa-user-plus:before,
.sp-btn .fa-users:before,.btn .fa-users:before {content:"\\e008";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-cogs:before,.btn .fa-cogs:before {content:"\\e019";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-paper-plane:before,.btn .fa-paper-plane:before {content:"\\e171";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-play:before,.btn .fa-play:before {content:"\\e072";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-pause:before,.btn .fa-pause:before {content:"\\e073";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-bell:before,.btn .fa-bell:before {content:"\\e123";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-question-circle:before,.btn .fa-question-circle:before {content:"\\e085";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-info-circle:before,.btn .fa-info-circle:before {content:"\\e086";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-clock:before,.btn .fa-clock:before {content:"\\e023";font-family:"Glyphicons Halflings" !important;}
.sp-btn .fa-phone:before,.btn .fa-phone:before {content:"\\e183";font-family:"Glyphicons Halflings" !important;}


/* Large, consistent glyphs for all icon actions, including legacy anchors. */
a .glyphicon,button .glyphicon,input + .glyphicon,
.employee-edit-icon .glyphicon,.sp-leave-action .glyphicon {font-size:23px !important;line-height:1.1;vertical-align:middle;}
.employee-edit-icon,.sp-leave-action {display:inline-flex !important;align-items:center;justify-content:center;min-width:40px;min-height:40px;text-decoration:none !important;}
.employee-edit-icon:hover,.sp-leave-action:hover {color:#173f63 !important;background:#edf2f7 !important;border-radius:6px;}

</style>
<?php
        echo '<script type="text/javascript" src = "'.$RootPath.'/Javascripts/jquery.min.js"></script>
        <script type="text/javascript" src = "'.$RootPath.'/Javascripts/jquery-1.12.0.min.js"></script>
        <script type="text/javascript" src = "'.$RootPath.'/Javascripts/bootstrap.js"></script>
        <script type="text/javascript" src = "'.$RootPath.'/Javascripts/bootstrap.min.js"></script>
        <script type="text/javascript" src = "'.$RootPath.'/Javascripts/jquery.tablesorter.pager.js"></script>
        <script type="text/javascript" src = "'.$RootPath.'/Javascripts/jquery.dataTables.min.js"></script>
        <script type="text/javascript" src = "'.$RootPath.'/Javascripts/MiscFunctions.js"></script> 
        <script type="text/javascript" src = "'.$RootPath.'/Ajax/jquerryhr.js"></script>';
        
        echo '</head><body>';
	echo '<input type="hidden" name="Lang" id="Lang" value="'.$Lang.'" /><div class="container">';

?>
