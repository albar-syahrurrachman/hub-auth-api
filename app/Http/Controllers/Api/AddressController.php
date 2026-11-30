<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AddressController extends Controller
{
    /**
     * Ambil daftar alamat milik pengguna saat ini (terautentikasi Sanctum)
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $addresses = UserAddress::where('user_id', $user->id)
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar alamat berhasil dimuat.',
            'data' => $addresses->map->toEcosystemArray(),
        ]);
    }

    /**
     * Simpan alamat baru pengguna
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $payload = $this->resolveAddressPayload($request, $user);

        $address = UserAddress::create(array_merge($payload, [
            'user_id' => $user->id,
            'user_uuid' => $user->uuid,
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil disimpan.',
            'data' => $address->toEcosystemArray(),
        ], Response::HTTP_CREATED);
    }

    /**
     * Lihat detail alamat
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $address = UserAddress::where('user_id', $user->id)->where('id', $id)->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'success' => true,
            'data' => $address->toEcosystemArray(),
        ]);
    }

    /**
     * Perbarui alamat
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $address = UserAddress::where('user_id', $user->id)->where('id', $id)->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $payload = $this->resolveAddressPayload($request, $user, isUpdate: true);
        $address->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil diperbarui.',
            'data' => $address->fresh()->toEcosystemArray(),
        ]);
    }

    /**
     * Hapus alamat
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $address = UserAddress::where('user_id', $user->id)->where('id', $id)->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $address->delete();

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil dihapus.',
        ]);
    }

    /**
     * Jadikan sebagai alamat utama
     */
    public function setPrimary(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $address = UserAddress::where('user_id', $user->id)->where('id', $id)->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $address->update(['is_primary' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Alamat utama berhasil ditetapkan.',
            'data' => $address->fresh()->toEcosystemArray(),
        ]);
    }

    // =========================================================================
    // JALUR KOMUNIKASI INTERNAL MICROSERVICE (Header: X-Internal-Secret)
    // =========================================================================

    /**
     * Ambil alamat pengguna berdasarkan UUID (Machine-to-Machine)
     */
    public function indexInternal(Request $request, string $uuid): JsonResponse
    {
        $user = User::where('uuid', $uuid)->first();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $addresses = UserAddress::where('user_id', $user->id)
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $addresses->map->toEcosystemArray(),
        ]);
    }

    /**
     * Sinkronisasikan / Tambahkan alamat pengguna dari aplikasi ekosistem (Cukon / Trolia)
     */
    public function syncInternal(Request $request, string $uuid): JsonResponse
    {
        $user = User::where('uuid', $uuid)->first();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $payload = $this->resolveAddressPayload($request, $user);

        // Jika ada id atau remote reference yang sama, update atau buat baru
        $address = null;
        if ($request->filled('hub_address_id')) {
            $address = UserAddress::where('user_id', $user->id)
                ->where('id', $request->input('hub_address_id'))
                ->first();
        }

        if ($address) {
            $address->update($payload);
        } else {
            $address = UserAddress::create(array_merge($payload, [
                'user_id' => $user->id,
                'user_uuid' => $user->uuid,
            ]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil disinkronisasikan ke Hub Auth.',
            'data' => $address->fresh()->toEcosystemArray(),
        ]);
    }

    /**
     * Hapus alamat pengguna via internal secret
     */
    public function destroyInternal(Request $request, string $uuid, int $id): JsonResponse
    {
        $user = User::where('uuid', $uuid)->first();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $address = UserAddress::where('user_id', $user->id)->where('id', $id)->first();
        if ($address) {
            $address->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil dihapus dari Hub Auth.',
        ]);
    }

    /**
     * Resolusi payload cerdas yang mengakomodasi alias nama kolom dari Cukon & Trolia
     */
    private function resolveAddressPayload(Request $request, User $user, bool $isUpdate = false): array
    {
        $rules = [
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address_text' => [$isUpdate ? 'sometimes' : 'required_without_all:alamat_lengkap,detail,full_address', 'string'],
            'alamat_lengkap' => ['sometimes', 'nullable', 'string'],
            'detail' => ['sometimes', 'nullable', 'string'],
            'full_address' => ['sometimes', 'nullable', 'string'],
            'benchmark' => ['sometimes', 'nullable', 'string', 'max:255'],
            'patokan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'landmark' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nama_penerima' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'nomor_telepon' => ['sometimes', 'nullable', 'string', 'max:50'],
            'nomor_whatsapp' => ['sometimes', 'nullable', 'string', 'max:50'],
            'recipient_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'latitude' => ['sometimes', 'nullable', 'numeric'],
            'lat' => ['sometimes', 'nullable', 'numeric'],
            'longitude' => ['sometimes', 'nullable', 'numeric'],
            'lng' => ['sometimes', 'nullable', 'numeric'],
            'is_primary' => ['sometimes', 'nullable', 'boolean'],
            'is_utama' => ['sometimes', 'nullable', 'boolean'],
        ];

        $request->validate($rules);

        $addressText = $request->input('address_text')
            ?? $request->input('alamat_lengkap')
            ?? $request->input('detail')
            ?? $request->input('full_address');

        $benchmark = $request->input('benchmark')
            ?? $request->input('patokan')
            ?? $request->input('landmark');

        $recipientName = $request->input('recipient_name')
            ?? $request->input('nama_penerima')
            ?? $user->name;

        $phone = $request->input('recipient_phone')
            ?? $request->input('nomor_whatsapp')
            ?? $request->input('phone')
            ?? $request->input('nomor_telepon')
            ?? $user->phone;

        $lat = $request->input('latitude') ?? $request->input('lat');
        $lng = $request->input('longitude') ?? $request->input('lng');

        $isPrimary = $request->boolean('is_primary', false)
            || $request->boolean('is_utama', false);

        $payload = [];
        if ($request->has('label') || ! $isUpdate) {
            $payload['label'] = trim((string) ($request->input('label') ?: 'Rumah'));
        }
        if ($addressText !== null) {
            $payload['address_text'] = trim((string) $addressText);
        }
        if ($benchmark !== null || ! $isUpdate) {
            $payload['benchmark'] = $benchmark !== null ? trim((string) $benchmark) : null;
        }
        if ($recipientName !== null || ! $isUpdate) {
            $payload['recipient_name'] = trim((string) $recipientName);
        }
        if ($phone !== null || ! $isUpdate) {
            $payload['phone'] = trim((string) $phone);
        }
        if ($lat !== null || ! $isUpdate) {
            $payload['latitude'] = $lat !== null ? (float) $lat : null;
        }
        if ($lng !== null || ! $isUpdate) {
            $payload['longitude'] = $lng !== null ? (float) $lng : null;
        }
        if ($request->has('is_primary') || $request->has('is_utama') || ! $isUpdate) {
            $payload['is_primary'] = $isPrimary;
        }

        return $payload;
    }
}
