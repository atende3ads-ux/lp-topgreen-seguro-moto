<?php
// Modelo do config.php que fica só no servidor, em
// /home2/hg3ads37/topgreen-leads-private/config.php (fora do Git: o repositório é público).
// Cada destino é opcional; o lead só sai de "pending" quando todos os destinos ligados o receberem.
return [
    // Cenário do Make só para leads da LP (controle de leads + WhatsApp).
    'make_webhook_url' => 'https://hook.us2.make.com/SEU-WEBHOOK',

    // Aba "Leads LP Top Green" pelo Apps Script (apps-script/Code.gs). Apague as duas linhas para desligar.
    'webhook_url' => 'https://script.google.com/macros/s/SEU-DEPLOY/exec',
    'token' => 'MESMO-VALOR-DE-TOPGREEN_WEBHOOK_TOKEN',
];
