<?php

namespace Tests\Unit;

use App\Rules\StratumUrl;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class StratumUrlTest extends TestCase
{
    #[Test]
    public function it_accepts_only_tcp_and_ssl_stratum_urls(): void
    {
        $rule = new StratumUrl;

        $this->assertTrue($rule->passes('stratum+tcp://pool.example.com:3333'));
        $this->assertTrue($rule->passes('stratum+ssl://pool.example.com:3334/'));
        $this->assertTrue($rule->passes('stratum+tcp://10.0.0.5:3333'));

        $this->assertFalse($rule->passes('stratum+tls://pool.example.com:3333'));
        $this->assertFalse($rule->passes('stratum://pool.example.com:3333'));
        $this->assertFalse($rule->passes('stratum+tcp://pool.example.com:0'));
        $this->assertFalse($rule->passes('stratum+tcp://-bad-.example.com:3333'));
        $this->assertFalse($rule->passes("stratum+tcp://pool.example.com:3333\0"));
    }
}
