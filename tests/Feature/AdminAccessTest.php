<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function routesAdmin(): array
    {
        return [
            'tableau de bord' => ['admin.dashboard'],
            'catégories' => ['admin.categories.index'],
            'produits' => ['admin.products.index'],
        ];
    }

    #[DataProvider('routesAdmin')]
    public function test_un_visiteur_est_redirige_vers_la_connexion(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    #[DataProvider('routesAdmin')]
    public function test_un_client_connecte_recoit_403(string $route): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get(route($route))->assertForbidden();
    }

    #[DataProvider('routesAdmin')]
    public function test_un_admin_accede(string $route): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route($route))->assertOk();
    }
}
