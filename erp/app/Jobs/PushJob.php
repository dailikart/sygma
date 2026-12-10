<?php

namespace App\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;

/**
 * Sends one phone notification (Web Push) to some users. Run by the same worker as emails.
 */
class PushJob extends BaseJob implements JobInterface
{
    protected int $tries = 1;

    public function process()
    {
        \App\Libraries\WebPush::toUsers($this->data['users'], $this->data['message']);
    }
}
