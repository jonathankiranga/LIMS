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
       <link href="'.$RootPath.'/css/fontawesome6.4.0.all.min.css" rel="stylesheet" type="text/css" />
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
/* Use native Font Awesome 6 icons; do not remap icon code points to another font. */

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
        
        echo '<script type="text/javascript">
(function () {
    "use strict";

    function disableAutofill(root) {
        root = root || document;

        if (root.tagName && root.tagName.toLowerCase() === "form") {
            root.setAttribute("autocomplete", "off");
        }

        var forms = root.querySelectorAll ? root.querySelectorAll("form") : [];
        for (var i = 0; i < forms.length; i++) {
            forms[i].setAttribute("autocomplete", "off");
        }

        var fields = root.querySelectorAll ? root.querySelectorAll("input, select, textarea") : [];
        for (var j = 0; j < fields.length; j++) {
            var field = fields[j];
            var type = (field.getAttribute("type") || "text").toLowerCase();

            if (type !== "hidden" && type !== "submit" && type !== "button" &&
                type !== "reset" && type !== "image") {
                field.setAttribute("autocomplete", "off");
            }
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", function () {
            disableAutofill(document);
        });
    } else {
        disableAutofill(document);
    }

    if (window.MutationObserver) {
        var observer = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                for (var j = 0; j < mutations[i].addedNodes.length; j++) {
                    var node = mutations[i].addedNodes[j];
                    if (node.nodeType === 1) {
                        disableAutofill(node);
                    }
                }
            }
        });

        observer.observe(document.documentElement, { childList: true, subtree: true });
    }
})();
</script>';
        echo '</head><body>';
	echo '<input type="hidden" name="Lang" id="Lang" value="'.$Lang.'" /><div class="container">';

?>
