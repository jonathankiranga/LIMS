<?php
// Dashboard with iframe navigation
$PageSecurity = 0;
$PathPrefix = './';
$AllowAnyone = false;
error_reporting(E_ALL);
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');

$Title = _('Smarternow CRM');
include($PathPrefix . 'includes/header.inc');

// Handle expired API sessions consistently across SmartCRM pages.
echo '<script src="javascripts/crm-session.js"></script>';

$CurrencySymbol = isset($CurrencySymbol) ? $CurrencySymbol : 'KSh ';
?>
<style>
html,body{margin:0;padding:0;height:100%;overflow:hidden;width:100%;font-family:"Segoe UI",Arial,sans-serif;background:#f5f5f5;color:#3b3b3b}
*{box-sizing:border-box}
#smartcrm-app{display:grid;grid-template-columns:218px minmax(0,1fr);grid-template-rows:56px minmax(0,1fr);height:100vh;width:100%;background:#f5f5f5}
#smartcrm-header{grid-column:1/-1;grid-row:1;background:#714b67;color:#fff;padding:0 20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 1px 3px rgba(0,0,0,.18);z-index:2}
#smartcrm-header .brand{font-size:20px;font-weight:600;display:flex;align-items:center;gap:10px;letter-spacing:.1px}
#smartcrm-header .brand span{display:flex;align-items:center;gap:9px}
#smartcrm-header .user-info{display:flex;align-items:center;gap:18px;font-size:13px}
#smartcrm-header .user-info a{color:#fff;text-decoration:none;padding:7px 10px;border:1px solid rgba(255,255,255,.4);border-radius:3px}
#smartcrm-header .user-info a:hover{background:rgba(255,255,255,.12)}
#smartcrm-nav{grid-column:1;grid-row:2;background:#fff;border-right:1px solid #dedede;padding:14px 9px;display:flex;flex-direction:column;align-items:stretch;gap:3px;overflow-y:auto}
#smartcrm-nav:before{content:"WORKSPACE";font-size:10px;font-weight:700;letter-spacing:1px;color:#999;padding:8px 12px 10px}
#smartcrm-nav a{display:flex;align-items:center;min-height:38px;padding:9px 12px;color:#555;text-decoration:none;border-radius:3px;font-size:13px;font-weight:500;border-left:3px solid transparent}
#smartcrm-nav a:hover{background:#f5f1f4;color:#714b67}
#smartcrm-nav a.active{background:#eee7ec;color:#714b67;border-left-color:#714b67;font-weight:600}
#smartcrm-main{grid-column:2;grid-row:2;min-width:0;min-height:0;display:flex;flex-direction:column;overflow:hidden;background:#f5f5f5}
#smartcrm-breadcrumb{height:42px;flex:0 0 42px;background:#fff;padding:12px 22px;font-size:12px;color:#777;border-bottom:1px solid #dedede}
#smartcrm-breadcrumb a{color:#017e84;text-decoration:none}
#smartcrm-breadcrumb span{color:#333;font-weight:600}
#contentFrame{width:100%;height:100%;min-height:0;flex:1;border:0;background:#f5f5f5;display:block}
@media(max-width:760px){#smartcrm-app{grid-template-columns:1fr;grid-template-rows:54px auto minmax(0,1fr)}#smartcrm-header{grid-column:1;grid-row:1;padding:0 12px}#smartcrm-header .brand{font-size:17px}#smartcrm-nav{grid-column:1;grid-row:2;flex-direction:row;overflow-x:auto;overflow-y:hidden;padding:6px;gap:4px;border-right:0;border-bottom:1px solid #dedede}#smartcrm-nav:before{display:none}#smartcrm-nav a{white-space:nowrap;min-height:34px;padding:7px 10px;border-left:0;border-bottom:2px solid transparent}#smartcrm-nav a.active{border-bottom-color:#714b67}#smartcrm-main{grid-column:1;grid-row:3}#smartcrm-breadcrumb{height:34px;flex-basis:34px;padding:9px 12px}}
</style>

<div id="smartcrm-app">
    <div id="smartcrm-header">
        <div class="brand">
            <span>🚀 SmartCRM</span>
        </div>
        <div class="user-info">
            <span><?php echo htmlspecialchars($_SESSION['UsersRealName'] ?? $_SESSION['UserID'] ?? ''); ?></span>
            <a href="Logout.php">Logout</a>
        </div>
    </div>
    
    <div id="smartcrm-nav">
        <a href="dashboard_content.php" data-page="dashboard" class="active" target="contentFrame">Dashboard</a>
        <a href="Leads.php" data-page="leads" target="contentFrame">Leads</a>
        <a href="Customers.php" data-page="customers" target="contentFrame">Customers</a>
        <a href="QuotationRequests.php" data-page="quotationrequests" target="contentFrame">Quotation Requests</a>
        <a href="CRMChatter.php" data-page="chatter" target="contentFrame">Customer Chatter</a>
        <a href="Communications.php" data-page="communications" target="contentFrame">Communications</a>
        <a href="Reports.php" data-page="reports" target="contentFrame">Reports</a>
        <a href="Opportunities.php" data-page="opportunities" target="contentFrame">Pipeline</a>
        <a href="Automation.php" data-page="automation" target="contentFrame">Automation</a>
        <a href="SectorSetup.php" data-page="sectorsetup" target="contentFrame">Setup</a>
        <a href="ArchivedOpportunities.php" data-page="archivedopportunities" target="contentFrame">Archived</a>
        <a href="Help.php" data-page="help" target="contentFrame">Help</a>
    </div>
    
    <div id="smartcrm-main">
        <div id="smartcrm-breadcrumb">
            <a href="dashboard.php">Home</a> <span style="padding:0 7px;color:#aaa">/</span> <span id="crumb-current">Dashboard</span>
        </div>
        <iframe id="contentFrame" name="contentFrame" src="dashboard_content.php"></iframe>
    </div>
</div>

<script>
var CRM_CURRENCY_SYMBOL = '<?php echo $CurrencySymbol; ?>';

function updateBreadcrumb(page, title) {
    var crumbCurrent = document.getElementById('crumb-current');
    if (crumbCurrent) {
        crumbCurrent.textContent = title || page;
    }
}

function setActiveNav(link) {
    document.querySelectorAll('#smartcrm-nav a').forEach(function(a) {
        a.classList.remove('active');
    });
    link.classList.add('active');
}

// Handle nav clicks
document.querySelectorAll('#smartcrm-nav a').forEach(function(link) {
    link.addEventListener('click', function(e) {
        var page = this.getAttribute('data-page');
        var title = this.textContent;
        
        setActiveNav(this);
        updateBreadcrumb(page, title);
    });
});

// Handle iframe load to update nav state
document.getElementById('contentFrame').addEventListener('load', function() {
    try {
        var path = this.contentWindow.location.pathname;
        var pageName = path.split('/').pop().replace('.php', '');
        
        document.querySelectorAll('#smartcrm-nav a').forEach(function(link) {
            var href = link.getAttribute('href');
            if (href && href.indexOf(pageName) !== -1) {
                setActiveNav(link);
                updateBreadcrumb(link.getAttribute('data-page'), link.textContent);
            }
        });
    } catch(e) {
        // Cross-origin or other error - ignore
    }
});

// Adjust iframe on resize
window.addEventListener('resize', function() {
    // Iframe automatically fills remaining space via flex
});
</script>

<?php include($PathPrefix . 'includes/footer.inc'); ?>
