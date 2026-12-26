<?php

namespace Tests\Feature;

use App\Http\Modules\Admins\Models\Admin;
use App\Http\Modules\Banners\Models\Banner;
use App\Http\Modules\Brands\Models\Brand;
use App\Http\Modules\Cars\Models\Car;
use App\Http\Modules\Cities\Models\City;
use App\Http\Modules\Countries\Models\Country;
use App\Http\Modules\FavoriteCars\Models\FavoriteCar;
use App\Http\Modules\Governorates\Models\Governorate;
use App\Http\Modules\Models\Models\Model as CarModel;
use App\Http\Modules\Notifications\Models\Notification;
use App\Http\Modules\Sellers\Models\Seller;
use App\Http\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ApiAccessTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $otherUser;
    protected Seller $seller;
    protected Seller $otherSeller;
    protected Admin $admin;
    protected Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->user, $this->otherUser] = array_map(fn ($n) => User::create([
            'name' => "User {$n}",
            'email' => "user{$n}@example.com",
            'phone' => "0111111111{$n}",
            'password' => Hash::make('secret123'),
        ]), [1, 2]);

        [$this->seller, $this->otherSeller] = array_map(fn ($n) => Seller::create([
            'name' => "Seller {$n}",
            'email' => "seller{$n}@example.com",
            'password' => Hash::make('secret123'),
            'store_name' => ['en' => "Store {$n}", 'ar' => "معرض {$n}"],
            'bank_account' => 'EG123456789',
            'is_verified' => false,
            'is_active' => true,
        ]), [1, 2]);

        $this->admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->brand = Brand::create(['name' => ['en' => 'BMW', 'ar' => 'بي إم دبليو'], 'type' => 'car']);
    }

    private function createCar(Seller $seller, string $status = 'approved'): Car
    {
        $country = Country::firstOrCreate(['id' => 1], ['name' => ['en' => 'Egypt', 'ar' => 'مصر']]);
        $governorate = Governorate::firstOrCreate(['id' => 1], ['name' => ['en' => 'Cairo', 'ar' => 'القاهرة'], 'country_id' => $country->id]);
        $city = City::firstOrCreate(['id' => 1], ['name' => ['en' => 'Nasr City', 'ar' => 'مدينة نصر'], 'country_id' => $country->id, 'governorate_id' => $governorate->id]);
        $model = CarModel::firstOrCreate(['id' => 1], ['brand_id' => $this->brand->id, 'name' => ['en' => 'X5', 'ar' => 'إكس 5'], 'type' => 'car']);

        return Car::create([
            'seller_id' => $seller->id,
            'brand_id' => $this->brand->id,
            'model_id' => $model->id,
            'country_id' => $country->id,
            'governorate_id' => $governorate->id,
            'city_id' => $city->id,
            'type' => 'car',
            'title' => ['en' => 'BMW X5', 'ar' => 'بي إم دبليو X5'],
            'description' => ['en' => 'Mint', 'ar' => 'ممتازة'],
            'price' => 3000000,
            'year' => 2024,
            'mileage' => 12000,
            'transmission' => 'automatic',
            'fuel_type' => 'petrol',
            'drivetrain' => 'awd',
            'condition' => 'used',
            'status' => $status,
        ]);
    }

    public function test_guests_cannot_reach_personal_data(): void
    {
        foreach (['users', "users/{$this->user->id}", 'favorite_cars', 'notifications'] as $path) {
            $this->getJson("/api/user/{$path}")->assertStatus(401);
        }

        // Also without an Accept: application/json header
        $this->get('/api/user/users')->assertStatus(401);

        $this->patchJson("/api/user/users/{$this->user->id}", ['name' => 'Hacked'])->assertStatus(401);
        $this->deleteJson("/api/user/users/{$this->user->id}")->assertStatus(401);
        $this->assertSame('User 1', $this->user->fresh()->name);
    }

    public function test_guests_cannot_change_public_resources(): void
    {
        $banner = Banner::create(['image_path' => 'https://example.com/a.jpg', 'is_active' => true, 'type' => 'hero']);

        $this->getJson('/api/user/brands')->assertStatus(200);
        $this->getJson('/api/user/banners')->assertStatus(200);

        $this->deleteJson("/api/user/brands/{$this->brand->id}")->assertStatus(403);
        $this->deleteJson("/api/user/banners/{$banner->id}")->assertStatus(403);
        $this->postJson('/api/user/cars', [])->assertStatus(403);
        $this->postJson('/api/user/cities/bulk', [])->assertStatus(403);

        $this->assertNotNull($this->brand->fresh());
        $this->assertNotNull($banner->fresh());
    }

    public function test_sellers_cannot_change_the_shared_brand_list(): void
    {
        Passport::actingAs($this->seller, [], 'api_seller');

        $this->getJson('/api/seller/brands')->assertStatus(200);
        $this->deleteJson("/api/seller/brands/{$this->brand->id}")->assertStatus(403);
    }

    public function test_user_can_only_manage_their_own_account(): void
    {
        Passport::actingAs($this->user, [], 'api');

        $this->getJson('/api/user/users')->assertStatus(403);
        $this->getJson("/api/user/users/{$this->otherUser->id}")->assertStatus(403);
        $this->patchJson("/api/user/users/{$this->otherUser->id}", ['name' => 'Hacked'])->assertStatus(403);
        $this->deleteJson("/api/user/users/{$this->otherUser->id}")->assertStatus(403);

        $response = $this->patchJson("/api/user/users/{$this->user->id}", [
            'name' => 'New Name',
            'is_active' => false,
            'password' => 'plain-text',
        ])->assertStatus(200);

        $response->assertJsonPath('data.name', 'New Name')->assertJsonMissingPath('data.password');

        $user = $this->user->fresh();
        $this->assertTrue((bool) $user->is_active);
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public function test_admin_still_manages_users_without_seeing_passwords(): void
    {
        Passport::actingAs($this->admin, [], 'api_admin');

        $this->getJson('/api/admin/users')->assertStatus(200)->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.password');
        $this->patchJson("/api/admin/users/{$this->user->id}", ['is_active' => false])->assertStatus(200);
        $this->assertFalse((bool) $this->user->fresh()->is_active);

        $this->postJson('/api/user/auth/login', ['email' => 'user1@example.com', 'password' => 'secret123'])->assertStatus(403);
    }

    public function test_only_admins_can_register_admins(): void
    {
        $payload = [
            'name' => 'New Admin',
            'email' => 'new@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ];

        $this->postJson('/api/admin/auth/register', $payload)->assertStatus(401);
        $this->assertSame(1, Admin::count());
    }

    public function test_tokens_do_not_work_for_another_account_type(): void
    {
        // A client saved without a provider, as older Passport installs created it
        app(ClientRepository::class)->createPersonalAccessGrantClient('Legacy')->forceFill(['provider' => null])->save();

        $headers = ['Authorization' => 'Bearer ' . $this->user->createToken('Api Token')->accessToken];

        $this->postJson('/api/user/auth/me', [], $headers)->assertStatus(200)->assertJsonPath('data.id', $this->user->id);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/seller/auth/me', $headers)->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/users', $headers)->assertStatus(401);
    }

    public function test_car_page_hides_private_seller_and_visitor_data(): void
    {
        $car = $this->createCar($this->seller);
        FavoriteCar::create(['user_id' => $this->user->id, 'car_id' => $car->id]);

        $data = $this->getJson("/api/user/cars/{$car->id}")->assertStatus(200)->json('data');

        $this->assertArrayNotHasKey('bank_account', $data['seller']);
        $this->assertSame([['id' => $this->user->id]], $data['favorites']);
    }

    public function test_unpublished_cars_are_only_visible_to_their_seller_and_admins(): void
    {
        $this->createCar($this->seller);
        $pending = $this->createCar($this->seller, 'pending');

        $this->getJson('/api/user/cars?page=1')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/user/cars?page=1&filter[status]=pending')->assertJsonPath('meta.total', 0);
        $this->assertNull($this->getJson("/api/user/cars/{$pending->id}")->json('data.id'));

        Passport::actingAs($this->seller, [], 'api_seller');
        $this->getJson('/api/seller/cars?page=1')->assertJsonPath('meta.total', 2);
        $this->getJson("/api/seller/cars/{$pending->id}")->assertJsonPath('data.id', $pending->id);
    }

    public function test_seller_browsing_the_public_site_sees_every_showroom(): void
    {
        $this->createCar($this->seller);
        $this->createCar($this->otherSeller);

        Passport::actingAs($this->seller, [], 'api_seller');

        $this->getJson('/api/user/cars?page=1')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/seller/cars?page=1')->assertJsonPath('meta.total', 1);
    }

    public function test_favorites_are_private_and_can_be_toggled(): void
    {
        $car = $this->createCar($this->seller);
        $favorite = FavoriteCar::create(['user_id' => $this->otherUser->id, 'car_id' => $car->id]);

        $this->getJson("/api/user/cars?page=1&filter[user_id]={$this->otherUser->id}")->assertJsonPath('meta.total', 0);

        Passport::actingAs($this->user, [], 'api');

        $this->getJson('/api/user/favorite_cars')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson("/api/user/cars?page=1&filter[user_id]={$this->otherUser->id}")->assertJsonPath('meta.total', 0);
        $this->deleteJson("/api/user/favorite_cars/{$favorite->id}");
        $this->assertNotNull($favorite->fresh());

        $this->postJson("/api/user/cars/{$car->id}/favorite")->assertStatus(200)->assertJsonPath('data.is_favorited', true);
        $this->getJson("/api/user/cars?page=1&filter[user_id]={$this->user->id}")->assertJsonPath('meta.total', 1);
    }

    public function test_sellers_only_see_their_own_notifications(): void
    {
        foreach ([$this->seller, $this->otherSeller] as $seller) {
            Notification::create([
                'seller_id' => $seller->id,
                'type' => 'general',
                'title' => ['en' => 'Hi', 'ar' => 'أهلا'],
                'body' => ['en' => 'Hi', 'ar' => 'أهلا'],
            ]);
        }
        $theirs = Notification::where('seller_id', $this->otherSeller->id)->first();

        Passport::actingAs($this->seller, [], 'api_seller');

        $this->getJson('/api/seller/notifications')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->getJson("/api/seller/notifications/{$theirs->id}")->assertStatus(403);
        $this->deleteJson("/api/seller/notifications/{$theirs->id}")->assertStatus(403);
        $this->postJson('/api/seller/notifications', [])->assertStatus(422);
    }

    public function test_repeated_wrong_logins_are_blocked(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->postJson('/api/user/auth/login', ['email' => 'user1@example.com', 'password' => 'wrong'])->assertStatus(401);
        }

        $this->postJson('/api/user/auth/login', ['email' => 'user1@example.com', 'password' => 'wrong'])->assertStatus(429);
        $this->postJson('/api/user/auth/login', ['email' => 'user2@example.com', 'password' => 'wrong'])->assertStatus(401);
    }

    public function test_registration_ignores_fields_that_are_not_on_the_form(): void
    {
        $this->postJson('/api/user/auth/register', [
            'id' => 999,
            'name' => 'New',
            'email' => 'new@example.com',
            'phone' => '01000000000',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $created = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertNotSame(999, $created->id);
        $this->assertTrue(Hash::check('secret123', $created->password));
    }
}
