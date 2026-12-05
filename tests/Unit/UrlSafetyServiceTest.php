<?php

namespace Tests\Unit;

use App\Services\UrlSafetyService;
use Tests\TestCase;

class UrlSafetyServiceTest extends TestCase
{
    public function test_blocks_private_loopback_and_non_http_urls(): void
    {
        $service = new UrlSafetyService();

        $this->assertFalse($service->validatePublicUrl('http://127.0.0.1/admin', false)['safe']);
        $this->assertFalse($service->validatePublicUrl('http://169.254.169.254/latest/meta-data', false)['safe']);
        $this->assertFalse($service->validatePublicUrl('http://10.0.0.5/secret', false)['safe']);
        $this->assertFalse($service->validatePublicUrl('http://192.168.1.1/', false)['safe']);
        $this->assertFalse($service->validatePublicUrl('http://localhost:8000', false)['safe']);
        $this->assertFalse($service->validatePublicUrl('ftp://example.com/file', false)['safe']);
        $this->assertFalse($service->validatePublicUrl('file:///etc/passwd', false)['safe']);
    }

    public function test_allows_valid_public_http_and_https_urls(): void
    {
        $service = new UrlSafetyService();

        $this->assertTrue($service->validatePublicUrl('https://example.com/menu', false)['safe']);
        $this->assertTrue($service->validatePublicUrl('http://websites.co.in', false)['safe']);
    }
}

