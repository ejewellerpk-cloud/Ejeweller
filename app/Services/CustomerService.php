<?php

namespace App\Services;

use Exception;
use App\Enums\Ask;
use App\Models\User;
use App\Enums\Role as EnumRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Http\Requests\CustomerRequest;
use App\Http\Requests\PaginateRequest;
use App\Http\Requests\ChangeImageRequest;
use App\Http\Requests\UserChangePasswordRequest;
use App\Libraries\QueryExceptionLibrary;


class CustomerService
{
    public object $user;
    public array $phoneFilter = ['phone'];
    public array $roleFilter = ['role_id'];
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
                ->where(function ($query) {
                    $query->whereNull('is_guest')->orWhere('is_guest', '!=', Ask::YES);
                })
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
    public function store(CustomerRequest $request)
    {
        try {
            DB::transaction(function () use ($request) {
                $email = $request->email ? trim((string) $request->email) : null;
                $dial = \App\Libraries\AppLibrary::cleanDialCode($request->country_code) ?: '+92';
                $phone = $request->phone
                    ? \App\Libraries\AppLibrary::nationalPhone(trim((string) $request->phone), $dial)
                    : null;
                if ($phone === '') {
                    $phone = null;
                }
                $password = $request->filled('password')
                    ? (string) $request->password
                    : Str::random(12);

                $user = null;
                if ($email) {
                    $user = User::withTrashed()->where('email', $email)->first();
                }
                if (!$user && $phone) {
                    $user = User::withTrashed()
                        ->where(function ($q) use ($phone) {
                            $q->where('phone', $phone)->orWhere('phone', '0' . $phone);
                        })
                        ->first();
                }

                // Never reuse a staff account as a walk-in/customer record.
                if ($user && !$user->hasRole(EnumRole::CUSTOMER) && !$user->trashed()) {
                    $user = null;
                    if ($email && User::where('email', $email)->exists()) {
                        $email = null;
                    }
                    if ($phone && User::where('phone', $phone)->exists()) {
                        $phone = null;
                    }
                    if (!$email && !$phone) {
                        throw new Exception('A staff account already uses this contact. Use a different phone or email.', 422);
                    }
                }

                if ($user) {
                    $user->restore();
                    $user->update([
                        'name'              => $request->name,
                        'email'             => $email ?: $user->email,
                        'phone'             => $phone ?: $user->phone,
                        'username'          => $this->username($email, $phone),
                        'password'          => bcrypt($password),
                        'email_verified_at' => now(),
                        'status'            => $request->status,
                        'country_code'      => $dial,
                        'is_guest'          => Ask::NO,
                    ]);
                    $this->user = $user;
                } else {
                    $this->user = User::create([
                        'name'              => $request->name,
                        'email'             => $email,
                        'phone'             => $phone,
                        'username'          => $this->username($email, $phone),
                        'password'          => bcrypt($password),
                        'email_verified_at' => now(),
                        'status'            => $request->status,
                        'country_code'      => $dial,
                        'is_guest'          => Ask::NO,
                    ]);
                }
                $this->user->assignRole(EnumRole::CUSTOMER);
            });
            return $this->user;
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function update(CustomerRequest $request, User $customer)
    {
        try {
            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                DB::transaction(function () use ($customer, $request) {
                    $this->user               = $customer;
                    $this->user->name         = $request->name;
                    $this->user->email        = $request->email;
                    $this->user->phone        = $request->phone;
                    $this->user->status       = $request->status;
                    $this->user->country_code = $request->country_code;
                    $this->user->is_guest     = Ask::NO;
                    if ($request->password) {
                        $this->user->password = Hash::make($request->password);
                    }
                    $this->user->save();
                });
                return $this->user;
            } else {
                throw new Exception(trans('all.message.permission_denied'), 422);
            }
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function show(User $customer): User
    {
        try {
            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                return $customer;
            } else {
                throw new Exception(trans('all.message.permission_denied'), 422);
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function destroy(User $customer)
    {
        try {
            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles) && $customer->id != 2) {
                if ($customer->hasRole(EnumRole::CUSTOMER)) {
                    DB::transaction(function () use ($customer) {
                        $customer->addresses()->delete();
                        $customer->delete();
                    });
                } else {
                    throw new Exception(trans('all.message.permission_denied'), 422);
                }
            } else {
                throw new Exception(trans('all.message.permission_denied'), 422);
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    private function username(?string $email = null, ?string $phone = null): string
    {
        if ($email) {
            return explode('@', $email)[0] . mt_rand();
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits !== '') {
            return 'c' . $digits . mt_rand(100, 999);
        }

        return 'customer' . mt_rand();
    }

    /**
     * @throws Exception
     */
    public function changePassword(UserChangePasswordRequest $request, User $customer): User
    {
        try {
            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                $customer->password = Hash::make($request->password);
                $customer->save();
                return $customer;
            } else {
                throw new Exception(trans('all.message.permission_denied'), 422);
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function changeImage(ChangeImageRequest $request, User $customer): User
    {
        try {
            if (!in_array(EnumRole::CUSTOMER, $this->blockRoles)) {
                if ($request->image) {
                    $customer->clearMediaCollection('profile');
                    $customer->addMediaFromRequest('image')->toMediaCollection('profile');
                }
                return $customer;
            } else {
                throw new Exception(trans('all.message.permission_denied'), 422);
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }
}
