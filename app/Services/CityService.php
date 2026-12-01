<?php

namespace App\Services;



use App\Enums\Status;
use Carbon\Carbon;
use Exception;
use App\Models\City;
use App\Models\Country;
use App\Models\State;
use App\Libraries\AppLibrary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\CityRequest;
use App\Http\Requests\PaginateRequest;
use App\Libraries\QueryExceptionLibrary;
use Dipokhalder\Settings\Facades\Settings;

class CityService
{
    public object $city;
    protected array $cityFilter = [
        'name',
        'code',
        'state_id',
        'status',
    ];

    protected array $exceptFilter = [
        'excepts'
    ];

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

            return City::with('state')->where(function ($query) use ($requests) {
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->cityFilter)) {
                        if ($key == "state_id") {
                            $query->where($key, $request);
                        } else {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                    }

                    if (in_array($key, $this->exceptFilter)) {
                        $explodes = explode('|', $request);
                        if (is_array($explodes)) {
                            foreach ($explodes as $explode) {
                                $query->where('id', '!=', $explode);
                            }
                        }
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
    public function store(CityRequest $request)
    {
        try {
            $this->city = City::create([
                'name'             => $request->name,
                'state_id'         => $request->state,
                'status'           => $request->status,
            ]);
            return $this->city;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function update(CityRequest $request, City $city)
    {
        try {
            DB::transaction(function () use ($request, $city) {
                $city->name             = $request->name;
                $city->state_id         = $request->state;
                $city->status           = $request->status;
                $city->save();

                $this->city = $city;
            });
            return $this->city;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function destroy(City $city): void
    {
        try {
            $city->delete();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function citiesByState($state_name, $country_name = null)
    {
        $state = $this->resolveStateByName((string) $state_name, $country_name);

        if (!$state) {
            return [];
        }

        try {
            return City::with('state')
                ->where('status', Status::ACTIVE)
                ->where('state_id', $state->id)
                ->orderBy('name', 'asc')
                ->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Prefer country-scoped state (Pakistan Punjab ≠ India Punjab).
     */
    private function resolveStateByName(string $stateName, $countryName = null): ?State
    {
        $stateName = trim($stateName);
        if ($stateName === '') {
            return null;
        }

        $countryName = is_string($countryName) ? trim($countryName) : '';
        if ($countryName === '') {
            $countryName = trim((string) request('country', ''));
        }

        if ($countryName !== '') {
            $country = Country::where('name', '=', $countryName)->first();
            if ($country) {
                $state = State::where('name', '=', $stateName)
                    ->where('country_id', $country->id)
                    ->first();
                if ($state) {
                    return $state;
                }
            }
        }

        $companyCountryCode = Settings::group('company')->get('company_country_code');
        if ($companyCountryCode) {
            $companyCountry = Country::where('code', '=', $companyCountryCode)->first();
            if ($companyCountry) {
                $state = State::where('name', '=', $stateName)
                    ->where('country_id', $companyCountry->id)
                    ->first();
                if ($state) {
                    return $state;
                }
            }
        }

        // Last resort — ambiguous names like "Punjab" may pick the wrong country.
        return State::where('name', '=', $stateName)->orderBy('id')->first();
    }
}
