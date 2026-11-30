<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 402 insufficient_balance: the live account's wallet holds less than the price of one message.
 * Nothing was sent or charged.
 */
class InsufficientBalanceException extends DiOTPException
{
}
