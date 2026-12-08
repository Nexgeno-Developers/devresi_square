<?php
// app/helpers.php
use Carbon\Carbon;
use App\Models\AccountUser;
use App\Models\User;
use App\Models\Upload;
use App\Models\Property;
use Illuminate\Http\Request;
use App\Models\EmailTemplate;
use App\Models\BusinessSetting;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Support\AccountMembership;
use App\Support\AccountType;

if (!function_exists('getPoundSymbol')) {
    function getPoundSymbol()
    {
        return '£';
    }
}

if (!function_exists('flashValidationErrors')) {
    function flashValidationErrors(ValidationException $e)
    {
        foreach ($e->errors() as $fieldErrors) {
            foreach ($fieldErrors as $message) {
                flash()->error($message);
            }
        }
    }
}

if (!function_exists('get_setting')) {
    function get_setting($key, $default = null, $lang = false)
    {
        $settings = Cache::remember('business_settings', 86400, function () {
            return BusinessSetting::all();
        });

        if ($lang == false) {
            $setting = $settings->where('type', $key)->first();
        } else {
            $setting = $settings->where('type', $key)->where('lang', $lang)->first();
            $setting = !$setting ? $settings->where('type', $key)->first() : $setting;
        }
        return $setting == null ? $default : $setting->value;
    }
}

// if (!function_exists('overWriteEnvFile')) {
//     function overWriteEnvFile($type, $val)
//     {
//         $path = base_path('.env');
//         if (file_exists($path)) {
//             $val = '"'.trim($val).'"';
//             if(is_numeric(strpos(file_get_contents($path), $type)) && strpos(file_get_contents($path), $type) >= 0){
//                 file_put_contents($path, str_replace(
//                     $type.'="'.env($type).'"', $type.'='.$val, file_get_contents($path)
//                 ));
//             }
//             else{
//                 file_put_contents($path, file_get_contents($path)."\r\n".$type.'='.$val);
//             }
//         }
//     }
// }

if (!function_exists('site_header_logo_url')) {
    function site_header_logo_url(): string
    {
        $id = get_setting('header_logo');
        if (! empty($id)) {
            $asset = \App\Models\Upload::find($id);
            if ($asset) {
                return $asset->external_link ?: my_asset($asset->file_name);
            }
        }

        return static_asset('asset/images/resisquare-logo.svg');
    }
}

if (!function_exists('uploaded_asset')) {
    function uploaded_asset($id)
    {
        $asset = Cache::rememberForever('uploaded_asset_' . $id, function () use ($id) {
            return Upload::find($id);
        });

        if ($asset != null) {
            if ($asset->external_link) {
                return $asset->external_link;
            }
            if (is_string($asset->file_name) && str_starts_with($asset->file_name, 'private:')) {
                return route('download_attachment', $asset->id);
            }

            return my_asset($asset->file_name);
        }
        return static_asset('asset/img/placeholder.jpg');
    }
}
if (!function_exists('my_asset')) {
    /**
     * Generate an asset path for the application.
     *
     * @param string $path
     * @param bool|null $secure
     * @return string
     */
    function my_asset($path, $secure = null)
    {
        if (is_string($path) && str_starts_with($path, 'private:')) {
            // Private uploads are never publicly URL-addressable.
            return '#';
        }

        if (env('FILESYSTEM_DRIVER') == 's3') {
            return Storage::disk('s3')->url($path);
        } else {
            // return app('url')->asset('public/' . $path, $secure);

            if (env('ENVIRONMENT') == 'Production') {
                return app('url')->asset('public/' . $path, $secure);
            } else {
                return app('url')->asset('storage/' . $path, $secure);
            }
        }
    }
}

if (!function_exists('static_asset')) {
    /**
     * Generate an asset path for the application.
     *
     * @param string $path
     * @param bool|null $secure
     * @return string
     */
    function static_asset($path, $secure = null)
    {
        // return app('url')->asset('public/' . $path, $secure);

        if (env('ENVIRONMENT') == 'Production') {
            return app('url')->asset('public/' . $path, $secure);
        } else {
            return app('url')->asset($path, $secure);
        }
    }
}

if (!function_exists('getBaseURL')) {
    function getBaseURL()
    {
        $host = $_SERVER['HTTP_HOST'] ?? parse_url(config('app.url'), PHP_URL_HOST) ?? 'localhost';
        $root = '//' . $host;

        if (env('ENVIRONMENT') == 'Production' && ! empty($_SERVER['SCRIPT_NAME'])) {
            $root .= str_replace(basename($_SERVER['SCRIPT_NAME']), '', $_SERVER['SCRIPT_NAME']);
        }

        return $root;
    }
}

if (!function_exists('getFileBaseURL')) {
    function getFileBaseURL()
    {
        if (env('FILESYSTEM_DRIVER') == 's3') {
            return env('AWS_URL') . '/';
        } else {
            return getBaseURL() . '/storage/';
        }
    }
}

// highlights the selected navigation on admin panel
if (!function_exists('areActiveRoutes')) {
    function areActiveRoutes(array $routes, $output = 'active')
    {
        foreach ($routes as $route) {
            if (Route::currentRouteName() == $route)
                return $output;
        }
    }
}

if (!function_exists('current_user')) {
    /**
     * Get the currently authenticated user.
     *
     * @return User|null
     */
    function current_user(): ?User
    {
        return Auth::user();  // This is the best way to get the authenticated user
    }
}

if (!function_exists('current_account')) {
    /**
     * Get the selected SaaS account for the current request.
     */
    function current_account(): ?\App\Models\Account
    {
        return app(\App\Services\Saas\CurrentAccountService::class)->current();
    }
}

if (!function_exists('current_account_id')) {
    /**
     * Get the selected SaaS account id for the current request.
     */
    function current_account_id(): ?int
    {
        return app(\App\Services\Saas\CurrentAccountService::class)->currentId();
    }
}

if (!function_exists('safe_html')) {
    /**
     * Allowlisted HTML for rich-text fields (notes). Never use raw {!! $userInput !!}.
     */
    function safe_html(?string $html): string
    {
        return app(\App\Services\HtmlSanitizer::class)->sanitize($html);
    }
}

if (!function_exists('plain_text')) {
    /**
     * Readable text for a notice that may have been stored as email HTML.
     */
    function plain_text(?string $html): string
    {
        $withBreaks = str_replace('><', '> <', (string) $html);
        $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}

if (! function_exists('bypasses_account_scope')) {
    /**
     * True only for a Super Admin with no account selected (platform view).
     * Once a Super Admin works inside an account, they see that account's data only.
     */
    function bypasses_account_scope(?\App\Models\User $user = null): bool
    {
        $user = $user ?? Auth::user();

        if (! $user || ! $user->hasRole('Super Admin')) {
            return false;
        }

        return ! (function_exists('current_account_id') && current_account_id());
    }
}

if (!function_exists('ensureModelBelongsToCurrentAccount')) {
    /**
     * Abort when a normal user tries to access another account's model.
     */
    function ensureModelBelongsToCurrentAccount($model): void
    {
        $user = Auth::user();

        if (! $user || bypasses_account_scope($user)) {
            return;
        }

        if (! $model instanceof Model || ! Schema::hasColumn($model->getTable(), 'account_id')) {
            return;
        }

        abort_unless((int) ($model->account_id ?? 0) === (int) current_account_id(), 403);
    }
}

if (!function_exists('formatDate')) {
    /**
     * Format date to dd/mm/yyyy.
     *
     * @param  string  $date
     * @return string
     */
    function formatDate($date)
    {
        // Check if the date is not null or empty
        if ($date) {
            return Carbon::parse($date)->format('d/m/Y');
        }
        return null;  // Return null if no date is provided
    }
}

if (!function_exists('formatDateTime')) {
    /**
     * Format date & time to dd/mm/yyyy H:i A.
     *
     * @param  string  $dateTime
     * @return string|null
     */
    function formatDateTime($dateTime)
    {
        // Check if the dateTime is not null or empty
        if ($dateTime) {
            return Carbon::parse($dateTime)->format('d/m/Y h:i A');
        }
        return null;  // Return null if no date is provided
    }
}

if (!function_exists('booleanToYesNo')) {
    /**
     * Convert 0 or 1 to 'No' or 'Yes'.
     *
     * @param  int  $value
     * @return string
     */
    function booleanToYesNo($value)
    {
        return $value == 1 ? 'Yes' : 'No';
    }
}

if (!function_exists('booleanToString')) {
    /**
     * Convert a boolean (0 or 1) to custom string values.
     *
     * @param  int|bool  $value
     * @param  string  $trueText
     * @param  string  $falseText
     * @return string
     */
    function booleanToString($value, $trueText = 'Yes', $falseText = 'No')
    {
        return $value ? $trueText : $falseText;
    }
}


if (!function_exists('jsonDecodeAndPrint')) {
    /**
     * Decode a JSON string and return its values as a string.
     *
     * @param  string  $json
     * @param  string  $separator  The separator between items when printing (default is a comma)
     * @return string
     */
/*    function jsonDecodeAndPrint($json, $separator = ', ')
    {
        // Decode the JSON string into an array
        $decoded = json_decode($json, true);

        // Check for JSON errors
        if (json_last_error() !== JSON_ERROR_NONE) {
            return '';  // Return error message if decoding fails
        }

        // Return the values as a string with the given separator
        return implode($separator, $decoded);
    }*/
    
        /**
         * Decode a JSON string and return its values as a string.
         *
         * @param  mixed  $json  The JSON data, either as a string or an array.
         * @param  string  $separator  The separator between items when printing (default is a comma)
         * @return string
         */
        function jsonDecodeAndPrint($json, $separator = ', ')
        {
            // If $json is already an array, just use it
            if (is_array($json)) {
                $decoded = $json;
            } else {
                // Decode the JSON string into an array
                $decoded = json_decode($json, true);
            }
    
            // Check for JSON errors if it's a string
            if (!is_array($json) && json_last_error() !== JSON_ERROR_NONE) {
                return '';  // Return error message if decoding fails
            }
    
            // Return the values as a string with the given separator
            return implode($separator, $decoded);
        }
    
    
}

if (!function_exists('todayDate')) {
    /**
     * Get today's date in YYYY-MM-DD format.
     *
     * @return string
     */
    function todayDate()
    {
        return (new \DateTime())->format('d-m-Y');
    }
}

if (!function_exists('tomorrowDate')) {
    /**
     * Get tomorrow's date in YYYY-MM-DD format.
     *
     * @return string
     */
    function tomorrowDate()
    {
        return Carbon::tomorrow()->toDateString();
    }
}

if (!function_exists('convert_to_boolean')) {
    /**
     * Convert 'Yes'/'No' values to boolean true/false.
     *
     * @param string $value
     * @return bool
     */
    function convert_to_boolean($value)
    {
        return strtolower($value) === 'yes' ? true : false;
    }
}

if (!function_exists('beautify_string')) {
    /**
     * Replace hyphens, underscores, or special characters with spaces and convert to title case.
     *
     * @param string $value
     * @return string
     */
    function beautify_string($value)
    {
        // Replace hyphens and underscores with spaces
        $value = preg_replace('/[-_]+/', ' ', $value);

        // Convert to title case
        return ucwords($value);
    }
}

if (!function_exists('convert_to_uppercase')) {
    /**
     * Convert a string to uppercase.
     *
     * @param string $value
     * @return string
     */
    function convert_to_uppercase($value)
    {
        return strtoupper($value);
    }
}

if (!function_exists('convert_to_lowercase')) {
    /**
     * Convert a string to lowercase.
     *
     * @param string $value
     * @return string
     */
    function convert_to_lowercase($value)
    {
        return strtolower($value);
    }
}

if (!function_exists('capitalize_words')) {
    /**
     * Capitalize the first letter of each word in a string.
     *
     * @param string $value
     * @return string
     */
    function capitalize_words($value)
    {
        return ucwords(strtolower($value));
    }
}

if (!function_exists('capitalize_first_letter')) {
    /**
     * Capitalize the first letter of a string.
     *
     * @param string $value
     * @return string
     */
    function capitalize_first_letter($value)
    {
        return ucfirst(strtolower($value));
    }
}

if (!function_exists('searchProperties')) {
    function searchProperties(Request $request)
    {
        // Check if we are passing specific property IDs
        $ids = $request->input('ids');

        // If IDs are provided, fetch properties by IDs
        if ($ids) {
            $properties = Property::query()
                ->when(Auth::check() && ! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
                ->whereIn('id', $ids)
                ->get(['id', 'prop_ref_no', 'prop_name', 'line_1', 'line_2', 'city', 'country', 'postcode', 'specific_property_type', 'available_from']);  // Return only necessary fields
        } else {
            // If no IDs are passed, search properties based on the query (default behavior)
            $query = $request->input('query');
            $properties = Property::query()
                ->when(Auth::check() && ! bypasses_account_scope(), fn ($propertyQuery) => $propertyQuery->forAccount(current_account_id()))
                ->where(function ($propertyQuery) use ($query) {
                    $propertyQuery->where('prop_ref_no', 'LIKE', '%' . $query . '%')
                        ->orWhere('prop_name', 'LIKE', '%' . $query . '%')
                        ->orWhere('line_1', 'LIKE', '%' . $query . '%')
                        ->orWhere('line_2', 'LIKE', '%' . $query . '%')
                        ->orWhere('city', 'LIKE', '%' . $query . '%')
                        ->orWhere('country', 'LIKE', '%' . $query . '%')
                        ->orWhere('postcode', 'LIKE', '%' . $query . '%');
                })
                ->limit(10)
                ->get(['id', 'prop_ref_no', 'prop_name', 'line_1', 'line_2', 'city', 'country', 'postcode', 'specific_property_type', 'available_from']);
        }

        // Return the properties as JSON response
        return response()->json($properties->map(function ($property) {
            return [
                'id' => $property->id,
                'address' => trim($property->line_1 . ' ' . $property->line_2 . ', ' . $property->city . ', ' . $property->postcode) ?: 'N/A',
                'type' => trim($property->specific_property_type) ?: 'N/A',
                'availability' => trim($property->available_from) ?: 'N/A',
                'prop_ref_no' => trim($property->prop_ref_no) ?: 'N/A',
                'prop_name' => trim($property->prop_name) ?: 'N/A',
            ];
        }));
    }
}

if (!function_exists('getPropertyDetails')) {
    /**
     * Fetch specific property details by property ID and multiple column names.
     *
     * @param  int   $propertyId
     * @param  array $columns
     * @return string
     */
    function getPropertyDetails($propertyId, $columns = [])
    {
        // Log property_id to confirm it's being passed correctly
        Log::info('Fetching details for Property ID:', ['property_id' => $propertyId]);

        // Find the property by ID
        $property = Property::find($propertyId);

        // Log the property to confirm it was fetched
        Log::info('Property Details:', ['property' => $property]);

        if ($property) {
            // Initialize an empty array to store column values
            $propertyDetails = [];

            // Iterate over the given columns and get their values
            foreach ($columns as $column) {
                // Check if the column exists in the property model
                if (isset($property->$column)) {
                    // If the column exists, add its value to the array
                    $propertyDetails[] = trim($property->$column);
                } else {
                    // Log if the column doesn't exist or is null
                    Log::warning('Column does not exist in the Property model or is null:', ['column' => $column, 'property_id' => $propertyId]);
                }
            }

            // Log the column values before concatenation
            Log::info('Property Details (Trimmed):', ['property_details' => $propertyDetails]);

            // Concatenate the non-empty values with a space
            return implode(', ', array_filter($propertyDetails));
        }

        // If property is not found, log the issue and return a default message
        Log::warning('Property not found for ID:', ['property_id' => $propertyId]);
        return 'Property not found';
    }
}

if (!function_exists('getRepairCategoryDetails')) {
    /**
     * Fetch repair category details by ID.
     *
     * @param int $categoryId
     * @return string
     */
    function getRepairCategoryDetails($categoryId)
    {
        // Log the category ID for debugging
        Log::info('Fetching details for Repair Category ID:', ['category_id' => $categoryId]);

        // Find the repair category
        $category = \App\Models\RepairCategory::find($categoryId);

        // Log the category details
        Log::info('Repair Category Details:', ['category' => $category]);

        // Return the category name or a default message if not found
        if ($category) {
            return $category->name;  // Ensure that 'name' is the correct column
        }

        Log::warning('Repair Category not found for ID:', ['category_id' => $categoryId]);
        return 'Category not found';
    }
}

if (!function_exists('getFormattedRepairNavigation')) {
    /**
     * Convert stored repair_navigation (category ids) into human-readable category names.
     *
     * @param string $navigationString
     * @return string
     */
    function getFormattedRepairNavigation($navigationString)
    {
        // Decode the repair_navigation JSON string
        $categories = json_decode($navigationString, true);

        if (! is_array($categories)) {
            return is_string($navigationString) ? $navigationString : '';
        }

        // Initialize an empty array to store category names
        $categoryNames = [];

        // Loop through each level in the decoded categories array
        foreach ($categories as $level => $categoryId) {
            // Landlord raise-repair stores [{id, name}, ...] rather than plain IDs.
            if (is_array($categoryId)) {
                $name = $categoryId['name'] ?? null;
                $id = $categoryId['id'] ?? null;
                if (filled($name)) {
                    $categoryNames[] = (string) $name;
                    continue;
                }
                $categoryId = $id;
            }

            if (! is_numeric($categoryId)) {
                $categoryNames[] = is_string($categoryId) ? $categoryId : 'Unknown Category';
                continue;
            }

            // Fetch the category name by ID
            $category = \App\Models\RepairCategory::find((int) $categoryId);

            // If category exists, append the name; otherwise, append the ID
            if ($category) {
                $categoryNames[] = (string) $category->name;
            } else {
                $categoryNames[] = "Unknown Category (ID: $categoryId)";
            }
        }

        // Join the category names with " > " separator and return
        return implode(' > ', $categoryNames);
    }
}

if (! function_exists('property_lookup_on_current_account')) {
    function property_lookup_on_current_account($propertyId): bool
    {
        $accountId = (int) current_account_id();
        $property = Property::query()->find($propertyId);

        return $accountId > 0
            && $property
            && (int) $property->account_id === $accountId;
    }
}

if (! function_exists('forget_property_lookup_cache')) {
    function forget_property_lookup_cache(?int $accountId, ?int $propertyId): void
    {
        if (! $accountId || ! $propertyId) {
            return;
        }

        $key = "lookup_ver_{$accountId}_{$propertyId}";
        Cache::put($key, ((int) Cache::get($key, 1)) + 1, 86400);
    }
}

if (! function_exists('forget_user_address_cache')) {
    function forget_user_address_cache(?int $accountId, ?int $userId): void
    {
        if (! $accountId || ! $userId) {
            return;
        }

        Cache::forget("useraddr_{$accountId}_{$userId}");
    }
}

if (! function_exists('property_lookup_version')) {
    function property_lookup_version(int $accountId, int $propertyId): int
    {
        return (int) Cache::get("lookup_ver_{$accountId}_{$propertyId}", 1);
    }
}

if (!function_exists('get_users_by_property_and_role')) {
    /**
     * Users of a role on a property that belongs to the current account.
     *
     * @param int $propertyId
     * @param int $roleId
     * @return \Illuminate\Support\Collection
     */
    function get_users_by_property_and_role($propertyId, $roleId)
    {
        $accountId = (int) current_account_id();
        $property = Property::query()->find($propertyId);

        if (! $accountId || ! $property || (int) $property->account_id !== $accountId) {
            return collect();
        }

        $role = Role::findById($roleId);
        $memberIds = AccountUser::query()
            ->where('account_id', $accountId)
            ->where('status', 'active')
            ->pluck('user_id');
        $version = property_lookup_version($accountId, (int) $propertyId);

        return Cache::remember("users_{$accountId}_{$propertyId}_{$roleId}_{$version}", 60, function () use ($propertyId, $role, $memberIds) {
            return User::role($role->name)
                ->whereIn('id', $memberIds)
                ->whereRaw('JSON_CONTAINS(selected_properties, ?)', [json_encode((int) $propertyId)])
                ->get(['id', 'name', 'address_line_1', 'address_line_2', 'postcode', 'city', 'country', 'email', 'phone'])
                ->map(function ($user) {
                    return array_merge($user->toArray(), [
                        'full_address' => implode(', ', array_filter([
                            $user->address_line_1,
                            $user->address_line_2,
                            $user->postcode,
                            $user->city,
                            $user->country
                        ]))
                    ]);
                });
        });
    }
}

if (!function_exists('get_user_address_name_by_id')) {
    /**
     * Fetch a user's full address by its ID.
     *
     * @param int $userId
     * @return string
     */
    function get_user_address_name_by_id($userId)
    {
        $accountId = (int) current_account_id();
        $belongs = $accountId && AccountUser::query()
            ->where('account_id', $accountId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();

        if (! $belongs) {
            return 'N/A';
        }

        return Cache::remember("useraddr_safe_{$accountId}_{$userId}", 60, function () use ($userId) {
            $user = User::find($userId, [
                'name', 'address_line_1', 'address_line_2', 'postcode', 'city', 'country', 'email', 'phone'
            ]);

            if (!$user) {
                return 'N/A';
            }

            // Filter out empty address fields
            $addressParts = array_filter([
                $user->address_line_1,
                $user->address_line_2,
                $user->postcode,
                $user->city,
                $user->country
            ]);

            // If all address fields are empty, set a default message
            // Every value is user-entered and the result is printed with {!! !!}, so escape each one.
            $fullAddress = !empty($addressParts) ? e(implode(', ', $addressParts)) : 'Address not available';

            // Handle empty email and phone separately
            $email = !empty($user->email) ? 'Email: '.e($user->email) : '';
            $phone = !empty($user->phone) ? 'Phone: '.e($user->phone) : '';

            // Ensure email or phone is displayed, otherwise show a default message
            $userInfo = trim($email . '<br>' . $phone);
            if (empty($userInfo)) {
                $userInfo = 'User details not available';
            }

            // Return formatted user details as a string
            return '<strong>'.e($user->name).'</strong><br>'.$fullAddress.'<br>'.$userInfo;
        });
    }

}


if (!function_exists('get_tenants_by_property')) {
    /**
     * Fetch tenants by property ID using Eloquent relationships and include property address.
     *
     * @param int $propertyId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    function get_tenants_by_property($propertyId)
    {
        $accountId = (int) current_account_id();
        $property = Property::query()->find($propertyId);

        if (! $accountId || ! $property || (int) $property->account_id !== $accountId) {
            return collect();
        }

        $memberIds = AccountUser::query()
            ->where('account_id', $accountId)
            ->where('status', 'active')
            ->pluck('user_id');
        $version = property_lookup_version($accountId, (int) $propertyId);

        return Cache::remember("tenants_{$accountId}_{$propertyId}_{$version}", 60, function () use ($propertyId, $property, $memberIds) {

            // Define a default message if address is missing
            $defaultAddress = 'No address available';

            // Check if all address fields are empty
            $propertyAddress = null;
            if ($property) {
                $addressParts = array_filter([
                    $property->line_1 ?? '',
                    $property->line_2 ?? '',
                    $property->postcode ?? '',
                    $property->city ?? '',
                    $property->country ?? ''
                ]);

                // If all address fields are empty, use default message
                $propertyAddress = empty($addressParts) ? $defaultAddress : implode(', ', $addressParts);
            } else {
                $propertyAddress = $defaultAddress;  // If no property is found
            }

            return User::query()
                ->whereIn('id', $memberIds)
                ->whereHas('tenantMembers.tenancy', function ($query) use ($propertyId) {
                    $query->where('property_id', $propertyId);
                })->get(['id', 'name', 'email', 'phone'])->map(function ($tenant) use ($propertyAddress) {
                return array_merge($tenant->toArray(), [
                    'full_address' => $propertyAddress
                ]);
            });
        });
    }
}

if (!function_exists('generateReferenceNumber')) {
    /**
     * Generate a unique reference number for a given database table.
     *
     * This function retrieves the last inserted record from the specified table and column,
     * extracts the numerical part of the reference number, increments it, and returns a new
     * reference number formatted with a fixed prefix and zero-padded number.
     *
     * @param string $modelClass The Eloquent model class (e.g., Order::class).
     * @param string $column The column name where the reference number is stored.
     * @param string $prefix The prefix to use for the reference number.
     * @return string The newly generated reference number.
     */
    function generateReferenceNumber($modelClass, $column, $prefix)
    {
        return DB::transaction(function () use ($modelClass, $column, $prefix) {
            // Read the highest number already issued under this prefix. The
            // newest row alone is not enough: when it carries another format
            // (seeded or imported data) numbering restarted at 1 and repeated.
            $query = $modelClass::query();
            if (in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($modelClass), true)) {
                $query->withTrashed();
            }

            $candidates = $query->where($column, 'like', $prefix . '%')
                ->orderByRaw('LENGTH(' . $column . ') DESC')
                ->orderBy($column, 'desc')
                ->lockForUpdate()
                ->limit(50)
                ->pluck($column);

            $highest = 0;
            foreach ($candidates as $value) {
                if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', (string) $value, $matches)) {
                    $highest = max($highest, (int) $matches[1]);
                }
            }

            return $prefix . str_pad($highest + 1, 7, '0', STR_PAD_LEFT);
        });
    }
}

if (!function_exists('getInvoiceStatusBadge')) {
    function getInvoiceStatusBadge($statusId)
    {
        return [
            1 => 'bg-warning',  // Pending
            2 => 'bg-success',  // Paid
            3 => 'bg-danger',   // Overdue
            4 => 'bg-secondary' // Cancelled
        ][$statusId] ?? 'bg-dark';
    }
}

if (!function_exists('getInvoiceStatusText')) {
    function getInvoiceStatusText($statusId)
    {
        return [
            1 => 'Pending',
            2 => 'Paid',
            3 => 'Partially Paid',
            4 => 'Overdue',
            5 => 'Cancelled'
        ][$statusId] ?? 'Unknown';
    }
}

if (!function_exists('getInvoiceStatusDetails')) {
    function getInvoiceStatusDetails($statusId)
    {
        $statuses = [
            1 => ['text' => 'Pending',         'badge' => 'bg-warning'],
            2 => ['text' => 'Paid',            'badge' => 'bg-success'],
            3 => ['text' => 'Partially Paid',  'badge' => 'bg-info'],
            4 => ['text' => 'Overdue',         'badge' => 'bg-danger'],
            5 => ['text' => 'Cancelled',       'badge' => 'bg-secondary'],
        ];

        return $statuses[$statusId] ?? ['text' => 'Unknown', 'badge' => 'bg-dark'];
    }
}


if (!function_exists('get_property_address_by_id')) {
    /**
     * Fetch the address of a property by its ID and cache the result.
     *
     * @param int $propertyId
     * @return string
     */
    function get_property_address_by_id($propertyId)
    {
        return Cache::rememberForever("property_address_{$propertyId}", function () use ($propertyId) {
            $property = Property::where('id', $propertyId)->first(['line_1', 'line_2', 'postcode', 'city', 'country']);

            // Define a default message if address is missing
            $defaultAddress = 'No address available';

            // Check if all address fields are empty
            if ($property) {
                $addressParts = array_filter([
                    $property->line_1 ?? '',
                    $property->line_2 ?? '',
                    $property->postcode ?? '',
                    $property->city ?? '',
                    $property->country ?? ''
                ]);

                // If all address fields are empty, use default message
                return empty($addressParts) ? $defaultAddress : implode(', ', $addressParts);
            }

            return $defaultAddress;  // If no property is found
        });
    }
}

if (!function_exists('attachmentViewer')) {
    function attachmentViewer($fileUrl, $title = 'View Attachment', $buttonClass = 'btn btn-primary', $modalSize = 'lg', $customWidth = null, $customHeight = null)
    {
        if (!$fileUrl) {
            return '';
        }

        $fileExtension = pathinfo($fileUrl, PATHINFO_EXTENSION);
        $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $pdfExtensions = ['pdf'];

        $modalId = 'attachmentModal_' . md5($fileUrl);

        // Define Bootstrap modal size classes
        $modalSizeClass = '';
        if ($modalSize === 'sm') {
            $modalSizeClass = 'modal-sm';
        } elseif ($modalSize === 'lg') {
            $modalSizeClass = 'modal-lg';
        } elseif ($modalSize === 'xl') {
            $modalSizeClass = 'modal-xl';
        }

        // Generate the button
        $button = '<button type="button" class="' . $buttonClass . '" data-bs-toggle="modal" data-bs-target="#' . $modalId . '">' . $title . '</button>';

        // Generate the modal
        $modal = '<div class="modal fade" id="' . $modalId . '" tabindex="-1" aria-labelledby="' . $modalId . '_label" aria-hidden="true">
            <div class="modal-dialog ' . $modalSizeClass . ' modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="' . $modalId . '_label">Attachment Preview</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center" style="' . ($customWidth ? 'max-width:' . $customWidth . ';' : '') . ($customHeight ? 'height:' . $customHeight . '; overflow:auto;' : '') . '">';

        // Check file type and render accordingly
        if (in_array(strtolower($fileExtension), $imageExtensions)) {
            $modal .= '<img src="' . $fileUrl . '" class="img-fluid w-100"  style="height: auto !important;" alt="Attachment">';
        } elseif (in_array(strtolower($fileExtension), $pdfExtensions)) {
            $modal .= '<iframe src="' . $fileUrl . '" width="100%" height="500px" style="border: none;"></iframe>';
        } else {
            $modal .= '<p>Unable to preview this file type. <a href="' . $fileUrl . '" target="_blank">Download File</a></p>';
        }

        $modal .= '</div>
                </div>
            </div>
        </div>';

        return $button . $modal;
    }
}

if (!function_exists('safeAssignRoles')) {
    /**
     * Assign multiple roles with automatic creation and fallback
     * @param Model $model
     * @param string|array|\Spatie\Permission\Contracts\Role $roles
     */
    function safeAssignRoles(Model $model, $roles)
    {
        // Convert single role to array for consistent processing
        $roles = is_array($roles) ? $roles : [$roles];
        
        // Prepare role objects first
        $roleObjects = [];
        foreach ($roles as $role) {
            $roleObjects[] = is_string($role) ? Role::firstOrCreate(['name' => $role]) : $role;
        }

        DB::transaction(function () use ($model, $roleObjects) {
            try {
                // Attempt native assignment for all roles at once
                $model->assignRole($roleObjects);
            } catch (\Exception $e) {
                // Fallback: Handle all roles in bulk
                $existingRoles = $model->roles()->pluck('id')->toArray();
                $newRoles = [];

                foreach ($roleObjects as $role) {
                    if (!in_array($role->id, $existingRoles)) {
                        $newRoles[] = [
                            'role_id' => $role->id,
                            'model_type' => get_class($model),
                            'model_id' => $model->id,
                        ];
                    }
                }

                if (!empty($newRoles)) {
                    DB::table('model_has_roles')->insert($newRoles);
                    $model->unsetRelation('roles');
                }
            }
        });
    }

        // email template data
    if (!function_exists('get_email_template_data')) {
        function get_email_template_data($identifier, $colmn_name = null)
        {
            $value = optional(EmailTemplate::getByIdentifier($identifier))->{$colmn_name};
            return $value;
        }
    }
    
    if (!function_exists('render_template')) {
        /**
         * Render template HTML/text by replacing [[key]] placeholders with values.
         *
         * @param string $templateHtml
         * @param array $placeholders (associative: 'key' => 'value')
         * @param array $rawKeys Optional list of keys that should NOT be escaped (e.g. links)
         * @return string
         */
        function render_template(string $templateHtml, array $placeholders = [], array $rawKeys = []): string
        {
            $search = $replace = [];

            foreach ($placeholders as $key => $value) {
                $search[] = '[[' . $key . ']]';

                if (in_array($key, $rawKeys, true)) {
                    // raw insertion (not escaped)
                    $replace[] = $value;
                } else {
                    $replace[] = e($value);
                }
            }

            return str_replace($search, $replace, $templateHtml);
        }
    }

    if (! function_exists('replaceVariables')) {
        /**
         * Replace [[key]] placeholders with values (raw / unescaped).
         *
         * @param string $template
         * @param array $data
         * @return string
         */
        function replaceVariables(string $template, array $data = []): string
        {
            return render_template($template, $data, array_keys($data));
        }
    }

    if (!function_exists('booleanBadge')) {
        /**
         * Returns a badge HTML for boolean values.
         *
         * @param bool $value
         * @param string $trueText
         * @param string $falseText
         * @return string
         */
        function booleanBadge($value, $trueText = 'Yes', $falseText = 'No')
        {
            return $value
                ? '<span class="badge bg-success">' . e($trueText) . '</span>'
                : '<span class="badge bg-secondary">' . e($falseText) . '</span>';
        }
    }

    if (! function_exists('generateDocumentNumber')) {
        function generateDocumentNumber(string $docType = 'refund', string $prefix = 'RFND', $branchId = null): string
        {
            return DB::transaction(function () use ($docType, $prefix, $branchId) {
                $row = DB::table('document_sequences')
                    ->where('document_type', $docType)
                    ->where(function($q) use ($branchId) {
                        if (is_null($branchId)) {
                            $q->whereNull('branch_id');
                        } else {
                            $q->where('branch_id', $branchId);
                        }
                    })
                    ->lockForUpdate()
                    ->first();

                if (! $row) {
                    DB::table('document_sequences')->insert([
                        'document_type' => $docType,
                        'prefix' => $prefix,
                        'next_number' => 2,
                        'branch_id' => $branchId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $num = 1;
                } else {
                    $num = $row->next_number;
                    DB::table('document_sequences')->where('id', $row->id)
                        ->update(['next_number' => DB::raw('next_number + 1'), 'updated_at' => now()]);
                    if (is_null($prefix)) {
                        $prefix = $row->prefix;
                    }
                }

                return ($prefix ? $prefix . '-' : '') . str_pad($num, 6, '0', STR_PAD_LEFT);
            });
        }
    }

}

if (! function_exists('current_account_membership')) {
    /**
     * Active membership of the current user on the selected SaaS account.
     */
    function current_account_membership(?\App\Models\User $user = null): ?\App\Models\AccountUser
    {
        $user = $user ?? auth()->user();
        $accountId = current_account_id();

        if (! $user || ! $accountId) {
            return null;
        }

        return $user->accountUsers()
            ->where('account_id', $accountId)
            ->where('status', 'active')
            ->first();
    }
}

if (! function_exists('is_landlord_plan_user')) {
    /**
     * Paying landlord workspace operator (owner/admin on a landlord account).
     */
    function is_landlord_plan_user(?\App\Models\User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user || $user->isSuperAdmin()) {
            return false;
        }

        $account = current_account();
        $membership = current_account_membership($user);

        if (! $account || ! $membership) {
            return false;
        }

        if (AccountMembership::isLandlordWorkspaceOperator(
            $membership->member_type,
            $account->account_type
        )) {
            return true;
        }

        return AccountType::isLandlord($account->account_type)
            && (int) $account->owner_user_id === (int) $user->id
            && ! AccountMembership::isTenant($membership->member_type)
            && $membership->member_type !== AccountMembership::CONTRACTOR;
    }
}

if (! function_exists('sees_landlord_portfolio')) {
    /**
     * Landlord-account member who works the portfolio. Tenants and contractors stay on their own lists.
     */
    function sees_landlord_portfolio(?\App\Models\User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user || $user->isSuperAdmin()) {
            return false;
        }

        $account = current_account();
        $membership = current_account_membership($user);

        if (! $account || ! $membership || ! AccountType::isLandlord($account->account_type)) {
            return false;
        }

        return ! AccountMembership::isTenant($membership->member_type)
            && $membership->member_type !== AccountMembership::CONTRACTOR;
    }
}

if (! function_exists('is_tenant_portal_user')) {
    function is_tenant_portal_user(?\App\Models\User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user || $user->isSuperAdmin()) {
            return false;
        }

        $accountId = current_account_id();

        if (! $accountId) {
            return false;
        }

        return AccountUser::query()
            ->where('account_id', $accountId)
            ->where('user_id', $user->id)
            ->where('member_type', AccountMembership::TENANT)
            ->where('status', 'active')
            ->where('can_login', true)
            ->exists();
    }
}

if (! function_exists('can_view_contacts')) {
    function can_view_contacts(?\App\Models\User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return false;
        }

        return is_landlord_plan_user($user)
            || $user->can('view contacts')
            || $user->can('create contacts')
            || $user->can('edit contacts')
            || $user->can('delete contacts');
    }
}

if (! function_exists('can_create_contacts')) {
    function can_create_contacts(?\App\Models\User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return false;
        }

        return is_landlord_plan_user($user) || $user->can('create contacts');
    }
}

if (! function_exists('client_facing_contact_tabs')) {
    /**
     * Contact file tabs. Paying landlords see people + documents, not agency CRM.
     *
     * @return list<array{name: string}>
     */
    function client_facing_contact_tabs(?\App\Models\User $user = null): array
    {
        $tabs = [
            ['name' => 'Contact'],
            ['name' => 'Appointments'],
            ['name' => 'Link'],
            ['name' => 'Bank'],
            ['name' => 'Contact Owner'],
            ['name' => 'Letters'],
            ['name' => 'Compliance'],
            ['name' => 'Documents'],
            ['name' => 'Notes'],
            ['name' => 'Statement'],
        ];

        if (! is_landlord_plan_user($user)) {
            return $tabs;
        }

        $keep = ['Contact', 'Link', 'Compliance', 'Documents', 'Notes'];

        return array_values(array_filter(
            $tabs,
            fn (array $tab) => in_array($tab['name'], $keep, true)
        ));
    }
}

if (! function_exists('client_facing_property_tabs')) {
    /**
     * Property screen tabs for paying landlords.
     *
     * @return list<array{name: string}>
     */
    function client_facing_property_tabs(): array
    {
        return [
            ['name' => 'Property', 'label' => 'Overview'],
            ['name' => 'Tenancy'],
            ['name' => 'Owners'],
            ['name' => 'Media', 'label' => 'Photos'],
            ['name' => 'Compliance', 'label' => 'Certificates'],
            ['name' => 'Documents'],
        ];
    }
}

if (! function_exists('client_facing_repair_statuses')) {
    /**
     * @return list<string>
     */
    function client_facing_repair_statuses(?\App\Models\User $user = null): array
    {
        if (is_landlord_plan_user($user)) {
            return ['Pending', 'Reported', 'Under Process', 'Work Completed', 'Closed'];
        }

        return ['Pending', 'Reported', 'Under Process', 'Work Completed', 'Invoice Received', 'Invoice Paid', 'Closed'];
    }
}

if (! function_exists('property_create_url')) {
    /**
     * URL for adding a new property — landlords use the onboarding overlay.
     */
    function property_create_url(): string
    {
        if (is_landlord_plan_user()) {
            return route('admin.properties.index', ['add_property' => 1]);
        }

        return route('admin.properties.quick');
    }
}

if (! function_exists('rs_page_title')) {
    /**
     * Browser tab title when a view does not set its own @section('title').
     */
    function rs_page_title(): string
    {
        $brand = get_setting('website_name') ?: 'Resisquare';
        $labels = [
            'backend.dashboard' => 'Dashboard',
            'backend.home' => 'Home',
            'backend.billing.index' => 'Settings',
            'backend.events.calendar' => 'Calendar',
            'admin.properties.index' => 'Properties',
            'admin.tenancies.all' => 'Tenancies',
            'admin.tenancies.show' => 'Tenancy',
            'admin.tenancies.index' => 'Tenancies',
            'admin.tenancies.create' => 'Add tenancy',
            'admin.tenancies.edit' => 'Edit tenancy',
            'admin.tenancies.rent-ledger' => 'Rent ledger',
            'admin.properties.edit' => 'Edit property',
            'admin.property_repairs.show' => 'Repair',
            'admin.property_repairs.create' => 'Raise a repair',
            'admin.property_repairs.edit' => 'Edit repair',
            'admin.property_repairs.marketplace.find' => 'Find a contractor',
            'admin.property_repairs.job_offers.invoice' => 'Contractor invoice',
            'admin.property_repairs.job_offers.confirm' => 'Confirm job',
            'admin.compliance.bookings.show' => 'Compliance booking',
            'admin.compliance.bookings.find' => 'Find a contractor',
            'admin.compliance.bookings.invoice' => 'Contractor invoice',
            'admin.finance.rent-pay' => 'Pay rent',
            'backend.notifications.index' => 'Notifications',
            'backend.notifications.preferences' => 'Notification preferences',
            'backend.notifications.deliveries' => 'Notification history',
            'admin.owner-groups.index' => 'Owner groups',
            'admin.owner-groups.create' => 'New owner group',
            'admin.owner-groups.create_group' => 'New owner group',
            'admin.owner-groups.edit' => 'Edit owner group',
            'admin.owner-groups.show' => 'Owner group',
            'admin.portal-access.index' => 'Portal access',
            'admin.properties.soft_deleted' => 'Archived properties',
            'admin.finance.index' => 'Rent',
            'admin.finance.create' => 'Create Charge',
            'admin.finance.show' => 'Rent',
            'admin.people.index' => 'People',
            'backend.saas.accounts.index' => 'Accounts',
            'backend.saas.repair_desk.index' => 'Repair desk',
            'admin.compliance.index' => 'Compliance',
            'admin.documents.index' => 'Documents',
            'admin.property_repairs.index' => 'Repairs',
            'tenant.tenancy' => 'My tenancy',
            'tenant.rent' => 'Rent',
            'tenant.calendar' => 'Calendar',
            'tenant.maintenance' => 'Maintenance',
            'tenant.documents' => 'Documents',
            'tenant.profile' => 'Profile',
            'tenant.notifications' => 'Notifications',
            'portal.messages.index' => 'Messages',
            'portal.messages.archived' => 'Messages',
            'portal.messages.show' => 'Chat',
            'admin.messages.index' => 'Messages',
            'admin.messages.archived' => 'Messages',
            'admin.messages.show' => 'Chat',
            'admin.registrations.index' => 'Sign-ups',
            'admin.registrations.contractors.index' => 'Contractors',
            'admin.registrations.contractors.directory' => 'Contractors',
            'admin.registrations.contractors.show' => 'Contractor review',
            'admin.registrations.contractors.jobs' => 'Contractor jobs',
            'admin.registrations.contractors.payouts' => 'Contractor payouts',
            'admin.registrations.contractors.coverage' => 'Coverage gaps',
            'admin.registrations.contractors.settings' => 'Contractor settings',
            'contractor.jobs.index' => 'Jobs',
            'contractor.jobs.show' => 'Job',
            'contractor.jobs.compliance.show' => 'Compliance job',
            'contractor.jobs.invoice' => 'Invoice',
            'contractor.jobs.compliance.invoice' => 'Invoice',
            'contractor.messages.index' => 'Messages',
            'contractor.messages.archived' => 'Messages',
            'contractor.messages.show' => 'Chat',
            'admin.users.profile.show' => 'Profile',
            'admin.users.profile.edit' => 'Profile',
        ];
        $routeName = request()->route()?->getName() ?? '';
        $label = $labels[$routeName] ?? null;

        if (! $label && $routeName !== '') {
            // No hand-written label: build one from the route name ("backend.saas.plans.create" -> "Plans - new").
            $parts = array_values(array_filter(explode('.', $routeName)));
            while ($parts && in_array($parts[0], ['backend', 'admin', 'saas', 'accounting', 'masters'], true)) {
                array_shift($parts);
            }
            $verbs = ['create' => 'new', 'edit' => 'edit', 'show' => 'details', 'view' => 'details'];
            $verb = null;
            while ($parts && in_array(end($parts), ['index', 'list', 'all', 'create', 'edit', 'show', 'view'], true)) {
                $last = array_pop($parts);
                $verb = $verb ?? ($verbs[$last] ?? null);
            }
            if ($parts) {
                $label = \Illuminate\Support\Str::headline(str_replace('-', ' ', end($parts)));
                $label = rtrim($label, '.');
                if ($verb) {
                    $label .= ' - '.$verb;
                }
            }
        }

        return $label ? $label.' · '.$brand : $brand;
    }
}

if (! function_exists('rs_repair_status_label')) {
    function rs_repair_status_label(?string $status): string
    {
        return \App\Support\CrmLanguage::repairStatus($status);
    }
}

if (! function_exists('rs_money')) {
    /**
     * Always show sterling with £ for IN UI (minor units optional).
     */
    /**
     * Money for display. Uses the given ISO currency, else the current account's currency, else GBP.
     */
    function rs_money(int|float|string|null $amount, bool $fromMinor = false, ?string $currency = null): string
    {
        $value = ($amount === null || $amount === '')
            ? 0.0
            : ($fromMinor ? ((int) $amount) / 100 : (float) $amount);

        if ($currency === null) {
            try {
                $currency = function_exists('current_account') ? current_account()?->currency : null;
            } catch (\Throwable) {
                $currency = null;
            }
        }
        $currency = strtoupper(trim((string) ($currency ?: 'GBP')));

        $symbols = ['GBP' => '£', 'EUR' => '€', 'USD' => '$'];
        $sign = $value < 0 ? '-' : '';
        $formatted = number_format(abs($value), 2);

        return isset($symbols[$currency])
            ? $sign.$symbols[$currency].$formatted
            : $sign.$currency.' '.$formatted;
    }
}

if (! function_exists('rs_date')) {
    /**
     * Human date: 1 Jan 2026 (never Y-m-d in display).
     */
    function rs_date(mixed $value, string $fallback = '—'): string
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        try {
            $dt = $value instanceof \Carbon\CarbonInterface
                ? $value
                : \Carbon\Carbon::parse($value);
        } catch (\Throwable) {
            return $fallback;
        }

        return $dt->format('j M Y');
    }
}

if (! function_exists('rs_notice_html')) {
    /**
     * Tenant notice HTML: one brand spelling, and dates as 1 Nov 2026.
     */
    function rs_notice_html(?string $html): string
    {
        $html = str_replace('ResiSquare', 'Resisquare', (string) $html);

        return (string) preg_replace_callback(
            '/\b(\d{2})\/(\d{2})\/(\d{4})\b/',
            function (array $match): string {
                return rs_date($match[3].'-'.$match[2].'-'.$match[1], $match[0]);
            },
            $html
        );
    }
}

if (! function_exists('rs_notice_text')) {
    function rs_notice_text(?string $value): string
    {
        return plain_text(rs_notice_html($value));
    }
}

if (! function_exists('rs_datetime')) {
    /**
     * Human datetime: 1 Jan 2026, 14:30
     */
    function rs_datetime(mixed $value, string $fallback = '—'): string
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        try {
            $dt = $value instanceof \Carbon\CarbonInterface
                ? $value
                : \Carbon\Carbon::parse($value);
        } catch (\Throwable) {
            return $fallback;
        }

        return $dt->format('j M Y, H:i');
    }
}

if (! function_exists('rs_month')) {
    /**
     * Month label: January 2026
     */
    function rs_month(mixed $value, string $fallback = '—'): string
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        try {
            $dt = $value instanceof \Carbon\CarbonInterface
                ? $value
                : \Carbon\Carbon::parse($value);
        } catch (\Throwable) {
            return $fallback;
        }

        return $dt->format('F Y');
    }
}

if (! function_exists('rs_person')) {
    /**
     * Prefer name; never lead with email or system id.
     */
    function rs_person(?\App\Models\User $user, string $fallback = 'Someone'): string
    {
        if (! $user) {
            return $fallback;
        }

        $name = trim((string) ($user->name ?: ''));
        if ($name !== '') {
            return $name;
        }

        $first = trim(implode(' ', array_filter([
            $user->first_name ?? null,
            $user->last_name ?? null,
        ])));

        if ($first !== '') {
            return $first;
        }

        $email = trim((string) ($user->email ?: ''));

        return $email !== '' ? $email : $fallback;
    }
}

if (! function_exists('rs_property_title')) {
    /**
     * Human property title — address first, never RESISQ* alone as primary.
     */
    function rs_property_title(?\App\Models\Property $property, string $fallback = 'Property'): string
    {
        if (! $property) {
            return $fallback;
        }

        $label = trim((string) ($property->display_label ?: $property->short_title ?: ''));
        if ($label !== '' && ! preg_match('/^RESISQ/i', $label)) {
            return $label;
        }

        $line = trim(implode(', ', array_filter([
            $property->line_1,
            $property->postcode,
        ])));

        return $line !== '' ? $line : $fallback;
    }
}

if (! function_exists('rs_document_title')) {
    /**
     * Ban "Untitled" as a primary document label.
     */
    function rs_document_title(?string $title, ?string $type = null, string $fallback = 'Document'): string
    {
        $clean = trim((string) $title);
        if ($clean !== '' && ! preg_match('/^untitled$/i', $clean)) {
            return $clean;
        }

        $type = trim((string) $type);

        return $type !== '' ? $type : $fallback;
    }
}

if (! function_exists('rs_rent_title')) {
    /**
     * Prefer "September rent" over RENT-0003 as the primary label.
     */
    function rs_rent_title(?\App\Models\RentInvoice $invoice): string
    {
        if (! $invoice) {
            return 'Rent';
        }

        if ($invoice->period_start) {
            return rs_month($invoice->period_start).' rent';
        }

        if ($invoice->due_date) {
            return 'Rent due '.rs_date($invoice->due_date);
        }

        $no = trim((string) ($invoice->invoice_no ?: ''));

        return $no !== '' ? $no : 'Rent invoice';
    }
}

/*
{!! attachmentViewer(uploaded_asset($quoteAttachment), 'View Quote', 'btn btn-primary', 'lg') !!}
{!! attachmentViewer(uploaded_asset($quoteAttachment), 'View Quote', 'btn btn-primary', 'sm') !!}
{!! attachmentViewer(uploaded_asset($quoteAttachment), 'View Quote', 'btn btn-primary', 'xl') !!}
{!! attachmentViewer(uploaded_asset($quoteAttachment), 'View Quote', 'btn btn-primary', '', '600px', '400px') !!}
*/
