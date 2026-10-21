<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProfilePayload;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InternalProfileSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.internal_secret' => 'test-internal-secret']);
    }

    public function test_update_profile_applies_only_submitted_fields_and_returns_payload(): void
    {
        $user = User::factory()->create([
            'name' => 'Nama Awal',
            'tanggal_lahir' => '1990-01-02',
            'jenis_kelamin' => 'Laki-laki',
            'status_pernikahan' => 'Belum menikah',
        ]);

        $response = $this->withInternalSecret()->postJson('/api/v1/internal/update-profile', [
            'user_uuid' => $user->uuid,
            'name' => 'Nama Baru',
            'status_pernikahan' => 'Sudah menikah',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_uuid', $user->uuid)
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.tanggal_lahir', '1990-01-02')
            ->assertJsonPath('data.jenis_kelamin', 'Laki-laki')
            ->assertJsonPath('data.status_pernikahan', 'Sudah menikah');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nama Baru',
            'tanggal_lahir' => '1990-01-02',
            'jenis_kelamin' => 'Laki-laki',
            'status_pernikahan' => 'Sudah menikah',
        ]);
    }

    public function test_show_internal_returns_profile_payload_for_uuid(): void
    {
        $user = User::factory()->create([
            'avatar' => 'https://example.com/avatar.png',
            'tanggal_lahir' => '1990-01-02',
            'jenis_kelamin' => 'Laki-laki',
            'status_pernikahan' => 'Sudah menikah',
        ]);

        $response = $this->withInternalSecret()
            ->getJson('/api/v1/internal/users/' . $user->uuid);

        $response
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(ProfilePayload::from($user), $response->json('data'));
        $this->assertSame([
            'user_uuid',
            'name',
            'email',
            'phone',
            'avatar',
            'tanggal_lahir',
            'jenis_kelamin',
            'status_pernikahan',
            'date_of_birth',
            'gender',
            'marital_status',
        ], array_keys($response->json('data')));
    }

    public function test_show_internal_returns_not_found_for_unknown_uuid(): void
    {
        $this->withInternalSecret()
            ->getJson('/api/v1/internal/users/00000000-0000-4000-8000-000000000000')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'User tidak ditemukan',
            ]);
    }

    public function test_show_internal_rejects_missing_secret(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/internal/users/' . $user->uuid)
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden');
    }

    public function test_show_internal_rejects_wrong_secret(): void
    {
        $user = User::factory()->create();

        $this->withHeader('X-Internal-Secret', 'wrong-secret')
            ->getJson('/api/v1/internal/users/' . $user->uuid)
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden');
    }

    public function test_update_profile_only_if_empty_does_not_overwrite_populated_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Nama Hub',
            'tanggal_lahir' => '1990-01-02',
        ]);

        $response = $this->withInternalSecret()->postJson('/api/v1/internal/update-profile', [
            'user_uuid' => $user->uuid,
            'name' => 'Nama App',
            'tanggal_lahir' => '2000-03-04',
            'jenis_kelamin' => 'Perempuan',
            'only_if_empty' => true,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Hub')
            ->assertJsonPath('data.tanggal_lahir', '1990-01-02')
            ->assertJsonPath('data.jenis_kelamin', 'Perempuan');
    }

    public function test_update_profile_accepts_english_demographic_fields_and_persists_them(): void
    {
        $user = User::factory()->create([
            'tanggal_lahir' => '1990-01-02',
            'jenis_kelamin' => 'Laki-laki',
            'status_pernikahan' => 'Belum menikah',
        ]);

        $response = $this->withInternalSecret()->postJson('/api/v1/internal/update-profile', [
            'user_uuid' => $user->uuid,
            'date_of_birth' => '2000-03-04',
            'gender' => 'Perempuan',
            'marital_status' => 'Sudah menikah',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.date_of_birth', '2000-03-04')
            ->assertJsonPath('data.gender', 'Perempuan')
            ->assertJsonPath('data.marital_status', 'Sudah menikah')
            ->assertJsonPath('data.tanggal_lahir', '2000-03-04')
            ->assertJsonPath('data.jenis_kelamin', 'Perempuan')
            ->assertJsonPath('data.status_pernikahan', 'Sudah menikah');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'tanggal_lahir' => '2000-03-04',
            'jenis_kelamin' => 'Perempuan',
            'status_pernikahan' => 'Sudah menikah',
        ]);
    }

    public function test_update_profile_normalizes_supported_gender_values_for_both_field_names(): void
    {
        $user = User::factory()->create();
        $genderValues = [
            'male' => 'Laki-laki',
            'female' => 'Perempuan',
            'Laki-laki' => 'Laki-laki',
            'Perempuan' => 'Perempuan',
            'laki-laki' => 'Laki-laki',
            'perempuan' => 'Perempuan',
        ];

        foreach (['gender', 'jenis_kelamin'] as $field) {
            foreach ($genderValues as $value => $expected) {
                $this->withInternalSecret()
                    ->postJson('/api/v1/internal/update-profile', [
                        'user_uuid' => $user->uuid,
                        $field => $value,
                    ])
                    ->assertOk()
                    ->assertJsonPath('data.gender', $expected)
                    ->assertJsonPath('data.jenis_kelamin', $expected);

                $this->assertDatabaseHas('users', [
                    'id' => $user->id,
                    'jenis_kelamin' => $expected,
                ]);
            }
        }
    }

    public function test_update_profile_normalizes_supported_marital_status_values_for_both_field_names(): void
    {
        $user = User::factory()->create();
        $maritalStatusValues = [
            'single' => 'Belum menikah',
            'married' => 'Sudah menikah',
            'divorced' => 'Cerai',
            'Belum menikah' => 'Belum menikah',
            'Belum Menikah' => 'Belum menikah',
            'Sudah Menikah' => 'Sudah menikah',
            'Sudah menikah' => 'Sudah menikah',
            'belum menikah' => 'Belum menikah',
            'sudah menikah' => 'Sudah menikah',
            'Cerai' => 'Cerai',
            'belum_menikah' => 'Belum menikah',
            'sudah_menikah' => 'Sudah menikah',
            'cerai' => 'Cerai',
        ];

        foreach (['marital_status', 'status_pernikahan'] as $field) {
            foreach ($maritalStatusValues as $value => $expected) {
                $this->withInternalSecret()
                    ->postJson('/api/v1/internal/update-profile', [
                        'user_uuid' => $user->uuid,
                        $field => $value,
                    ])
                    ->assertOk()
                    ->assertJsonPath('data.marital_status', $expected)
                    ->assertJsonPath('data.status_pernikahan', $expected);

                $this->assertDatabaseHas('users', [
                    'id' => $user->id,
                    'status_pernikahan' => $expected,
                ]);
            }
        }
    }

    public function test_internal_profile_endpoint_rejects_wrong_secret(): void
    {
        $user = User::factory()->create();

        $this->withHeader('X-Internal-Secret', 'wrong-secret')
            ->postJson('/api/v1/internal/update-profile', [
                'user_uuid' => $user->uuid,
                'name' => 'Nama Baru',
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden');
    }

    public function test_update_profile_rejects_unknown_uuid(): void
    {
        $this->withInternalSecret()
            ->postJson('/api/v1/internal/update-profile', [
                'user_uuid' => '00000000-0000-4000-8000-000000000000',
                'name' => 'Nama Baru',
            ])
            ->assertUnprocessable();
    }

    public function test_update_avatar_stores_file_and_returns_public_url(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar' => null]);

        $response = $this->withInternalSecret()->post('/api/v1/internal/update-avatar', [
            'user_uuid' => $user->uuid,
            'photo' => UploadedFile::fake()->image('profile.png'),
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $avatarUrl = $response->json('data.avatar');
        $path = $user->fresh()->avatar;
        /** @var FilesystemAdapter $publicDisk */
        $publicDisk = Storage::disk('public');

        $this->assertStringStartsWith('avatars/', $path);
        $this->assertStringContainsString('/storage/' . $path, $avatarUrl);
        $this->assertTrue($publicDisk->exists($path));
    }

    public function test_update_avatar_rejects_non_image_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar' => null]);

        $this->withInternalSecret()->post('/api/v1/internal/update-avatar', [
            'user_uuid' => $user->uuid,
            'photo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertUnprocessable();

        $this->assertNull($user->fresh()->avatar);
        /** @var FilesystemAdapter $publicDisk */
        $publicDisk = Storage::disk('public');
        $this->assertSame([], $publicDisk->files('avatars'));
    }

    public function test_update_avatar_only_if_empty_preserves_existing_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar' => 'avatars/existing.png']);

        $response = $this->withInternalSecret()->post('/api/v1/internal/update-avatar', [
            'user_uuid' => $user->uuid,
            'photo' => UploadedFile::fake()->image('replacement.png'),
            'only_if_empty' => true,
        ]);
        /** @var FilesystemAdapter $publicDisk */
        $publicDisk = Storage::disk('public');

        $response
            ->assertOk()
            ->assertJsonPath('data.avatar', $publicDisk->url('avatars/existing.png'));

        $this->assertSame('avatars/existing.png', $user->fresh()->avatar);
        $this->assertSame([], $publicDisk->files('avatars'));
    }

    private function withInternalSecret(): static
    {
        return $this->withHeader('X-Internal-Secret', 'test-internal-secret');
    }
}