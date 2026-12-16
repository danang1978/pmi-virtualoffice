<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

Database::execute(
    "UPDATE ai_models SET model_id = 'gemini-3.5-flash-lite', display_name = 'Gemini 3.5 Flash Lite', is_default = 1, is_active = 1 WHERE model_id = 'gemini-2.5-flash'"
);
Database::execute(
    "UPDATE ai_models SET model_id = 'gemini-3.5-flash', display_name = 'Gemini 3.5 Flash' WHERE model_id = 'gemini-2.5-pro'"
);
echo "[OK] Model Gemini diperbarui ke gemini-3.5-flash-lite & gemini-3.5-flash.\n";
