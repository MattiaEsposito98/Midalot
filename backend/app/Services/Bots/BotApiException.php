<?php

namespace App\Services\Bots;

use RuntimeException;

/** Una chiamata API di un bot e' stata rifiutata (stato HTTP >= 400). */
class BotApiException extends RuntimeException
{
}
