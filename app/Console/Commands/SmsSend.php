<?php

namespace App\Console\Commands;

use App\Services\Sms\SmsService;
use Illuminate\Console\Command;

class SmsSend extends Command
{
    protected $signature = 'sms:send';

    protected $description = 'Send waiting SMS messages';

    public function handle(SmsService $sms): int
    {
        $this->info('Sent: '.$sms->run());

        return self::SUCCESS;
    }
}
