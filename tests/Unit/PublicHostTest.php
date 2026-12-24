<?php

namespace Tests\Unit;

use App\Exceptions\UserFacing;
use App\Support\PublicHost;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** An agency types the name of its mail server. It must not lead into our own network. */
class PublicHostTest extends TestCase
{
    #[TestWith(['127.0.0.1'])]
    #[TestWith(['10.1.2.3'])]
    #[TestWith(['172.17.0.1'])]
    #[TestWith(['192.168.1.10'])]
    #[TestWith(['169.254.169.254'])]
    #[TestWith(['100.64.0.1'])]
    #[TestWith(['0.0.0.0'])]
    #[TestWith(['localhost'])]
    public function test_our_own_network_is_out_of_reach(string $host): void
    {
        $this->expectException(UserFacing::class);
        PublicHost::address($host);
    }

    public function test_a_public_address_is_fine(): void
    {
        $this->assertSame('8.8.8.8', PublicHost::address('8.8.8.8'));
    }

    public function test_a_developer_may_use_their_own_machine(): void
    {
        config(['travelsetu.allow_private_hosts' => true]);
        $this->assertSame('localhost', PublicHost::address('localhost'));
    }
}
