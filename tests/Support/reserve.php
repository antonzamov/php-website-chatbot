<?php

declare(strict_types=1);

// Started several times by BudgetTest: waits for a common start and then
// reserves one cent after the other until nothing is left of a dollar.

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Guard\Budget;

require __DIR__ . '/../../autoload.php';

[, $database, $start] = $argv;
$budget = new Budget(new Database($database), 1.00);
$reserved = 0;

time_sleep_until((float) $start);

try {
    for (;;) {
        $budget->reserve(10_000);
        $reserved++;
    }
} catch (CannotAnswer) {
    echo $reserved;
}
