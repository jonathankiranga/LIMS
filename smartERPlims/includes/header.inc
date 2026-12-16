<?php
     $Title = isset($Title) ? $Title : '';
     $Lang = isset($Lang) ? $Lang : (isset($_SESSION['Lang']) ? $_SESSION['Lang'] : '');
     if (!isset($RootPath)){
                $RootPath = dirname(htmlspecialchars($_SERVER['PHP_SELF']));
                if ($RootPath == '/' OR $RootPath == "\\") {
                        $RootPath = '';
                }
        }

     echo '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">';
     echo '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>' . $Title . '</title>
       <meta charset="utf-8"><meta http-equiv="X-UA-Compatible" content="IE=edge">
       <meta name="viewport" content="width=device-width, initial-scale=1">
       <link rel="shortcut icon" href="'. $RootPath.'/comerp.ico" /><link rel="icon" href="' . $RootPath.'/comerp.ico" />
       <link href="'.$RootPath.'/javascripts/bootstrap.min.css" rel="stylesheet" type="text/css" />
       <link href="'.$RootPath.'/Datatables/jquery.dataTables.css" rel="stylesheet" type="text/css" />
       <link href="'.$RootPath.'/css/homepage.css" rel="stylesheet" type="text/css"/>
       <link href="'.$RootPath.'/css/smart-dialog.css" rel="stylesheet" type="text/css"/>'
     . '<link href="'.$RootPath.'/Datatables/datatables.min.css" rel="stylesheet" type="text/css"/>
       <link href="'.$RootPath.'/Datatables/jquery.dataTables.min.css" rel="stylesheet" type="text/css"/>
       <link href="'.$RootPath.'/javascripts/dist/css/tabulator.min.css" rel="stylesheet" type="text/css"/>
       <link href="'.$RootPath.'/css/erp-ui.css?v=1.0.0" rel="stylesheet" type="text/css"/>'
     . '<script type="text/javascript" src ="'.$RootPath.'/javascripts/3.5.1/jquery-3.5.1.js"></script>'
     . '<script type="text/javascript" src ="'.$RootPath.'/javascripts/jQueryUI-1.12.1/jquery-ui.min.js"></script>'
     . '<script type="text/javascript" src ="'.$RootPath.'/javascripts/bootstrap.min.js"></script>
        <script type="text/javascript" src ="'.$RootPath.'/javascripts/jquery.tablesorter.pager.js"></script>
        <script type="text/javascript" src ="'.$RootPath.'/javascripts/SmartDialog.js"></script>
        <script type="text/javascript" src ="'.$RootPath.'/javascripts/nicEdit-latest.js"></script>
        <script type="text/javascript" src ="'.$RootPath.'/javascripts/MiscFunctions.js?v=' . filemtime(dirname(__DIR__) . '/javascripts/MiscFunctions.js') . '"></script>
        <script type="text/javascript" src ="'.$RootPath.'/javascripts/JQueryclases.js"></script>
        <script type="text/javascript" src ="'.$RootPath.'/Datatables/datatables.min.js"></script>
        <script type="text/javascript" src ="'.$RootPath.'/javascripts/dist/js/tabulator.min.js"></script>';
     ?>
   <style>
  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0,0,0,0.4);
  }
  .modal-content {
    background-color: #fefefe;
    margin: 5% auto;
    padding: 20px;
    border: 1px solid #888;
    width: 80%;
    max-width: 800px;
  }
  .close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
  }
  .close:hover,
  .close:focus {
    color: black;
    text-decoration: none;
    cursor: pointer;
  }
  .accept {
    color:#21ba45 ;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
  }
  .accept:hover,
  .accept:focus {
    color: black;
    text-decoration: none;
    cursor: pointer;
  }
  .image-item {
    display: inline-block;
    margin: 10px;
    cursor: pointer;
  }
  .image-item.selected {
    border: 5px solid blue;
  }
</style>
<style>
#erp-global-help-launcher { position:fixed; right:22px; bottom:22px; z-index:19998; border:0; border-radius:24px; padding:11px 18px; background:#245b87; color:#fff; font:600 14px Arial,sans-serif; box-shadow:0 4px 16px rgba(0,0,0,.25); cursor:pointer; }
#erp-global-help-launcher:hover { background:#19476d; }
#erp-global-help-overlay { display:none; position:fixed; inset:0; z-index:20000; background:rgba(10,15,25,.68); padding:3vh 3vw; }
#erp-global-help-overlay.is-open { display:flex; align-items:center; justify-content:center; }
#erp-global-help-dialog { width:min(1200px,96vw); height:94vh; display:flex; flex-direction:column; overflow:hidden; border-radius:12px; background:#fff; box-shadow:0 20px 70px rgba(0,0,0,.4); }
#erp-global-help-titlebar { height:48px; flex:0 0 48px; display:flex; align-items:center; justify-content:space-between; padding:0 16px; background:#19476d; color:#fff; font:600 14px Arial,sans-serif; }
#erp-global-help-close { border:0; background:transparent; color:#fff; font-size:27px; cursor:pointer; padding:2px 8px; }
#erp-global-help-frame { width:100%; flex:1; border:0; background:#fff; }
body.erp-global-help-open { overflow:hidden; }
@media(max-width:600px) { #erp-global-help-overlay { padding:0; } #erp-global-help-dialog { width:100%; height:100%; border-radius:0; } #erp-global-help-launcher { right:12px; bottom:12px; } }
</style>
     <?php
        echo '</meta></meta></meta></head><body><div class="overlay"></div>';
        echo '<input type="hidden" name="Lang" id="Lang" value="'.$Lang.'" /><div style="padding:0;float:left;">';
     ?>
<button type="button" id="erp-global-help-launcher" aria-haspopup="dialog" aria-controls="erp-global-help-overlay">? Help</button>
<div id="erp-global-help-overlay" role="dialog" aria-modal="true" aria-labelledby="erp-global-help-heading">
    <div id="erp-global-help-dialog">
        <div id="erp-global-help-titlebar">
            <span id="erp-global-help-heading">Accounting System Help &amp; User Guide</span>
            <button type="button" id="erp-global-help-close" aria-label="Close Help">&times;</button>
        </div>
        <iframe id="erp-global-help-frame" title="Accounting System Help and User Guide" data-src="<?php $erpHelpScriptPath = str_replace(chr(92), '/', $_SERVER['SCRIPT_NAME'] ?? ''); $erpHelpMarker = '/smartERPlims/'; $erpHelpMarkerPos = stripos($erpHelpScriptPath, $erpHelpMarker); $erpHelpBasePath = ($erpHelpMarkerPos !== false) ? substr($erpHelpScriptPath, 0, $erpHelpMarkerPos + strlen('/smartERPlims')) : rtrim($RootPath, '/'); echo htmlspecialchars($erpHelpBasePath . '/Help.php?popup=1', ENT_QUOTES, 'UTF-8'); ?>"></iframe>
    </div>
</div>
<script>
(function () {
    var overlay = document.getElementById('erp-global-help-overlay');
    var opener = document.getElementById('erp-global-help-launcher');
    var closer = document.getElementById('erp-global-help-close');
    var frame = document.getElementById('erp-global-help-frame');
    function openHelp() {
        if (!frame.getAttribute('src')) frame.setAttribute('src', frame.getAttribute('data-src'));
        overlay.classList.add('is-open');
        document.body.classList.add('erp-global-help-open');
        closer.focus();
    }
    function closeHelp() {
        overlay.classList.remove('is-open');
        document.body.classList.remove('erp-global-help-open');
        opener.focus();
    }
    opener.addEventListener('click', openHelp);
    closer.addEventListener('click', closeHelp);
    overlay.addEventListener('click', function (event) { if (event.target === overlay) closeHelp(); });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && overlay.classList.contains('is-open')) closeHelp();
    });
})();
</script>