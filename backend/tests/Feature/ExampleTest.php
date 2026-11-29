<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_trang_cha_cong_khai_hien_thi_voi_khach(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Đăng ký tổ chức');
        $response->assertSee('Cổng thành viên');
    }

    public function test_healthcheck_hoat_dong(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_api_health_hoat_dong(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok');
    }
}
