<?php
return array(
    'webhook_url' => getenv('CRM_WEBHOOK_URL') ?: '',
    'shared_secret' => getenv('CRM_INTEGRATION_SECRET') ?: ''
);
?>
