<?php

namespace App\Services;

use Exception;
use App\Enums\Ask;
use App\Models\User;
use App\Enums\Role as EnumRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests\GuestRequest;
use App\Http\Requests\PaginateRequest;
use App\Http\Requests\ChangeImageRequest;
use App\Http\Requests\UserChangePasswordRequest;
use App\Libraries\QueryExceptionLibrary;

class GuestService
{
    public object $user;
    public array $userFilter = ['name', 'email', 'username', 'status', 'phone'];
    public array $blockRoles = [EnumRole::ADMIN];

    /**
     * @throws Exception
     */
    public function list(PaginateRequest $request)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';

            return User::with('media', 'addresses')
                ->withCount(['fcmTokens as active_fcm_tokens_count' => function ($query) {
                    $query->where('is_active', true);
                }])
                ->role(EnumRole::CUSTOMER)
                ->where('is_guest', Ask::YES)
                ->where(function ($query) use ($requests) {
                    foreach ($requests as $key => $request) {
                        if (in_array($key, $this->userFilter)) {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                    }

                    if (array_key_exists('push_notifications', $requests) && $requests['push_notifications'] !== null && $requests['push_notifications'] !== '') {
                        $wantsPush = (int) $requests['push_notifications'] === 1;
                        if ($wantsPush) {
                            $query->where(function ($pushQuery) {
                                $pushQuery->whereHas('fcmTokens', fn ($q) => $q->where('is_active', true))
                                    ->orWhereNotNull('web_token')
                                    ->orWhereNotNull('device_token');
                            });
                        } else {
                            $query->whereDoesntHave('fcmTokens', fn ($q) => $q->where('is_active', true))
                                ->whereNull('web_token')
                                ->whereNull('device_token');
                        }
                    }
                })->orderBy($orderColumn, $orderType)->$method(
                    $methodValue
                );
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function update(GuestRequest $request, User $guest)
    {
        try {
            $this->ensureGuest($guest);

            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                DB::transaction(function () use ($guest, $request) {
                    $this->user               = $guest;
                    $this->user->name         = $request->name;
                    $this->user->email        = $request->email;
                    $this->user->phone        = $request->phone;
                    $this->user->status       = $request->status;
                    $this->user->country_code = $request->country_code;
                    if ($request->password) {
                        $this->user->password = Hash::make($request->password);
                    }
                    $this->user->save();
                });
                return $this->user;
            }

            throw new Exception(trans('all.message.permission_denied'), 422);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function show(User $guest): User
    {
        try {
            $this->ensureGuest($guest);

            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                return $guest;
            }

            throw new Exception(trans('all.message.permission_denied'), 422);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function destroy(User $guest)
    {
        try {
            $this->ensureGuest($guest);

            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles) && $guest->hasRole(EnumRole::CUSTOMER)) {
                DB::transaction(function () use ($guest) {
                    $guest->addresses()->delete();
                    $guest->delete();
                });
            } else {
                throw new Exception(trans('all.message.permission_denied'), 422);
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function changePassword(UserChangePasswordRequest $request, User $guest): User
    {
        try {
            $this->ensureGuest($guest);

            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                $guest->password = Hash::make($request->password);
                $guest->save();
                return $guest;
            }

            throw new Exception(trans('all.message.permission_denied'), 422);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function changeImage(ChangeImageRequest $request, User $guest): User
    {
        try {
            $this->ensureGuest($guest);

            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                if ($request->image) {
                    $guest->clearMediaCollection('profile');
                    $guest->addMediaFromRequest('image')->toMediaCollection('profile');
                }
                return $guest;
            }

            throw new Exception(trans('all.message.permission_denied'), 422);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Convert a guest checkout user into a normal customer.
     *
     * @throws Exception
     */
    public function convertToCustomer(User $guest): User
    {
        try {
            $this->ensureGuest($guest);

            $guest->is_guest = Ask::NO;
            $guest->save();

            return $guest->fresh();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    private function ensureGuest(User $user): void
    {
        if ((int) $user->is_guest !== Ask::YES || !$user->hasRole(EnumRole::CUSTOMER)) {
            throw new Exception(trans('all.message.permission_denied'), 422);
        }
    }
}
