<?php
// Copy to /www/monstermakers-private/config.php, never put real secrets in Git.
return [
 'storage'=>'/www/monstermakers-private/orders',
 'openai_key'=>'REPLACE',
 'model'=>'gpt-image-1',
 'sync_token'=>'Bearer REPLACE_WITH_LONG_RANDOM_TOKEN',
 'customer_code'=>'REPLACE_WITH_EVENT_CODE',
 'daily_limit'=>30,
];
