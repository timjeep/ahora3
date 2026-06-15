<?php

namespace App\Http\Controllers;

use App\Http\Traits\AppVersion;
use App\Mail\ResetPassword;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppUserController extends Controller
{
    use AppVersion, SendsPasswordResetEmails;

    public function version(Request $request)
    {
        Log::info('AppAuthController::version', ['request' => $request->all()]);
        $this->updateAppVersion($request->input('version'));

        return response()->json(['pass' => true]);
    }

    public function login(Request $request)
    {
        Log::info('AppAuthController::login', ['request' => $request->all()]);
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255'],
            'device_name' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
            'version' => ['nullable', 'string', 'max:11'],
        ]);

        if ($validator->fails()) {
            Log::info('AppAuthController::login - validator fails', ['errors' => $validator->errors()]);
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $user = User::where('email', $request->input('email'))->whereRelation('companies', 'companies.id', config('company.id'))->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            Log::info('AppAuthController::login - invalid credentials', ['email' => $request->input('email')]);
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Credentials'], 401)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Credentials'], 401);
            }
        }
        $token = $user->createToken($request->input('device_name'));
        if ($request->has('version')) {
            $tokenId = $token->accessToken->id ?? $token->token->id;
            if ($tokenId !== null) {
                $this->updateAppVersionForToken($request->input('version'), $tokenId);
            }
        }

        if (config('Customer.id')) {
            $prefix = 'Customer';
        } else {
            $prefix = 'Company';
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'token' => $token->plainTextToken, 'user' => $user->apiUserInfo(), 's3' => ['key' => config('filesystems.disks.s3.key'), 'secret' => config('filesystems.disks.s3.secret')]])->getContent();
        } else {
            return response()->json(['pass' => true, 'token' => $token->plainTextToken, 'user' => $user->apiUserInfo(), 's3' => ['key' => config('filesystems.disks.s3.key'), 'secret' => config('filesystems.disks.s3.secret')]]);
        }
    }

    public function logout(Request $request)
    {
        Log::info('AppAuthController::logout', ['request' => $request->all()]);
        $request->user()->currentAccessToken()->delete();

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function requestPasswordReset(Request $request)
    {
        Log::info('AppAuthController::requestPasswordReset', ['request' => $request->all()]);
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $verify = User::where('email', $request->all()['email'])->exists();

        if ($verify) {
            $verify2 = DB::table('password_resets')->where([
                ['email', $request->all()['email']],
            ]);

            if ($verify2->exists()) {
                $verify2->delete();
            }

            $token = random_int(100000, 999999);
            $password_reset = DB::table('password_resets')->insert([
                'email' => $request->all()['email'],
                'token' => $token,
                'created_at' => Carbon::now(),
            ]);

            if ($password_reset) {
                Mail::to($request->all()['email'])->send(new ResetPassword($token));

                return response()->json(
                    [
                        'pass' => true,
                        'message' => 'Please check your email for a 6 digit pin',
                    ],
                    200
                );
            }
        } else {
            return response()->json(
                [
                    'pass' => true,
                    'error' => 'Please check your email for a 6 digit pin',
                ]
            );
        }
    }

    public function verifyPin(Request $request)
    {
        Log::info('AppAuthController::verifyPin', ['request' => $request->all()]);
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $check = DB::table('password_resets')->where([
            ['email', $request->all()['email']],
            ['token', $request->all()['token']],
        ]);

        if ($check->exists()) {
            $difference = Carbon::now()->diffInSeconds($check->first()->created_at);
            if ($difference > 3600) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Token Expired'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Token Expired'], 401);
                }
            }

            /*            $delete = DB::table('password_resets')->where([
                            ['email', $request->all()['email']],
                            ['token', $request->all()['token']],
                        ])->delete();*/

            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => true, 'message' => 'Token Valid. You can now reset your password.'], 200)->getContent();
            } else {
                return response()->json(['pass' => true, 'message' => 'Token Valid. You can now reset your password.'], 200);
            }
        } else {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid token'], 401)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid token'], 401);
            }
        }
    }

    public function resetPassword(Request $request)
    {
        Log::info('AppAuthController::resetPassword', ['request' => $request->all()]);
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required'],
            'device_name' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $check = DB::table('password_resets')->where([
            ['email', $request->all()['email']],
            ['token', $request->all()['token']],
        ]);

        if ($check->exists()) {
            $difference = Carbon::now()->diffInSeconds($check->first()->created_at);
            if ($difference > 3600) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Token Expired'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Token Expired'], 401);
                }
            }

            $delete = DB::table('password_resets')->where([
                ['email', $request->all()['email']],
                ['token', $request->all()['token']],
            ])->delete();

            $user = User::where('email', $request->input('email'));
            $user->update([
                'password' => Hash::make($request->input('password')),
            ]);

            $token = $user->first()->createToken($request->input('device_name'))->plainTextToken;
            //    $token = $user->createToken($request->input('device_name'));

            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => true, 'message' => 'Your password has been reset',  'token' => $token], 200)->getContent();
            } else {
                return response()->json(['pass' => true, 'message' => 'Your password has been reset',  'token' => $token], 200);
            }

        } else {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid token'], 401)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid token'], 401);
            }
        }
    }

    public function userList(Request $request)
    {
        Log::info('AppAuthController::userList', ['request' => $request->all()]);
        if (! Auth::user()->can('company users read') && ! Auth::user()->can('client client-user read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $company = Company::find(config('company.id'));
        $users = $company->users;

        $userList = [];

        foreach ($users as $user) {
            $userList[] = $user->apiUserInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'users' => $userList])->getContent();
        } else {
            return response()->json(['pass' => true, 'users' => $userList]);
        }
    }

    public function userAdd(Request $request)
    {
        Log::info('AppAuthController::userAdd', ['request' => $request->all()]);
        if (! Auth::user()->can('company user write') && ! Auth::user()->can('client client-user write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $user = User::where('email', trim(request()->input('email')))->first();
        if (! empty($user)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'User Exists'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'User Exists'], 404);
            }
        }

        $user = new User;
        $user->name = trim(request()->input('name'));
        $user->email = trim(request()->input('email'));
        $user->password = Hash::make(trim(request()->input('password')));
        $user->save();

        if (request()->has('roles') && ! empty(request()->input('roles'))) {
            $rolestrings = explode(',', request()->input('roles'));
            $roles = [];
            foreach (['Company %', 'Client %'] as $prefix) {
                $allRoles = Role::where('name', 'like', $prefix)->get();
                foreach ($allRoles as $role) {
                    if (in_array(Str::slug(substr($role->name, strlen($prefix) - 1)), $rolestrings)) {
                        $roles[] = $role;
                    }
                }
            }
            $user->syncRoles($roles);
        }

        if (request()->has('permissions') && ! empty(request()->input('permissions'))) {
            $permissionstrings = explode(',', request()->input('permissions'));
            $permissions = [];
            foreach (['company %', 'client %'] as $prefix) {
                $allPermissions = Permission::where('name', 'like', $prefix)->get();
                foreach ($allPermissions as $permission) {
                    if (in_array(Str::slug(substr($permission->name, strlen($prefix) - 1)), $permissionstrings)) {
                        $permissions[] = $permission;
                    }
                }
            }
            $user->syncPermissions($permissions);
        }

        if (request()->has('subscriptions') && ! empty(request()->input('subscriptions'))) {
            $subscriptionIds = explode(',', request()->input('subscriptions'));
            $user->syncSubscriptions($subscriptionIds);
        }

        $company = Company::find(config('company.id'));
        $user_list = $company->users()->pluck('user_id')->toArray();
        if (! in_array($user->id, $user_list)) {
            $company->users()->attach($user->id);
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'user' => $user->apiUserInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'user' => $user->apiUserInfo()]);
        }
    }

    public function userView(Request $request, int $user_id)
    {
        Log::info('AppAuthController::userView', ['request' => $request->all(), 'user_id' => $user_id]);
        if (! Auth::user()->can('company user read') && ! Auth::user()->can('client client-user read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $user = User::where('id', $user_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($user)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id], 404);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'user' => $user->apiUserInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'user' => $user->apiUserInfo()]);
        }
    }

    public function userUpdate(Request $request, int $user_id)
    {
        Log::info('AppAuthController::userUpdate', ['request' => $request->all(), 'user_id' => $user_id]);
        if (! Auth::user()->can('company user write') && ! Auth::user()->can('client client-user write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $user = User::where('id', $user_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($user)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id], 404);
            }
        }

        if (($user_id == 1) && (Auth::id() != 1)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        if (Auth::id() != $user_id) {
            if (! Auth::user()->can('company user write')) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
                }
            }
        }

        if (request()->has('name') && ! empty(trim(request()->input('name')))) {
            $user->name = trim(request()->input('name'));
        }

        if (request()->has('email') && ! empty(trim(request()->input('email')))) {
            $user->email = trim(request()->input('email'));
        }

        if (request()->has('password') && ! empty(trim(request()->input('password')))) {
            $user->password = Hash::make(trim(request()->input('password')));
        }

        $user->save();

        if (request()->has('roles') && ! empty(request()->input('roles'))) {
            $rolestrings = explode(',', request()->input('roles'));
            $roles = [];
            foreach (['Company %', 'Client %'] as $prefix) {
                $allRoles = Role::where('name', 'like', $prefix)->get();
                foreach ($allRoles as $role) {
                    if (in_array(Str::slug(substr($role->name, strlen($prefix) - 1)), $rolestrings)) {
                        $roles[] = $role;
                    }
                }
            }
            $user->syncRoles($roles);
        }

        if (request()->has('permissions') && ! empty(request()->input('permissions'))) {
            $permissionstrings = explode(',', request()->input('permissions'));
            $permissions = [];
            foreach (['company %', 'client %'] as $prefix) {
                $allPermissions = Permission::where('name', 'like', $prefix)->get();
                foreach ($allPermissions as $permission) {
                    if (in_array(Str::slug(substr($permission->name, strlen($prefix) - 1)), $permissionstrings)) {
                        $permissions[] = $permission;
                    }
                }
            }
            $user->syncPermissions($permissions);
        }

        if (request()->has('subscriptions')) {
            if (empty(request()->input('subscriptions'))) {
                $subscriptionIds = [];
            } else {
                $subscriptionIds = explode(',', request()->input('subscriptions'));
            }
            $user->syncSubscriptions($subscriptionIds);
        }

        if (request()->has('customers')) {
            if (empty(request()->input('customers'))) {
                $customerIds = [];
            } else {
                $customerIds = explode(',', request()->input('customers'));
            }
            $user->customers()->sync($customerIds);
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'user' => $user->apiUserInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'user' => $user->apiUserInfo()]);
        }
    }

    public function userDelete(Request $request, int $user_id)
    {
        Log::info('AppAuthController::userDelete', ['request' => $request->all(), 'user_id' => $user_id]);
        if (! Auth::user()->can('company user write') && ! Auth::user()->can('client client-user write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $user = User::where('id', $user_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($user)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id], 404);
            }
        }

        $user->delete();

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function userResetPassword(Request $request, int $user_id)
    {
        Log::info('AppAuthController::userResetPassword', ['request' => $request->all(), 'user_id' => $user_id]);
        if (! Auth::user()->can('company user write') && ! Auth::user()->can('client client-user write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $user = User::where('id', $user_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($user)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id], 404);
            }
        }

        try {
            $status = $this->broker()->sendResetLink(['email' => $user->email]);
            switch ($status) {
                case 'passwords.sent':
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => true, 'message' => 'Reset Password Email sent.  Check your inbox.'])->getContent();
                    } else {
                        return response()->json(['pass' => true, 'message' => 'Reset Password Email sent.  Check your inbox.'], 200);
                    }
                default:
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Email send failed ='.$status])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Email send failed ='.$status], 401);
                    }
            }

        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'error='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'error='.$e->getMessage()], 401);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function userResetMfa(Request $request, int $user_id)
    {
        Log::info('AppAuthController::userResetMfa', ['request' => $request->all(), 'user_id' => $user_id]);
        if (! Auth::user()->can('company user write') && ! Auth::user()->can('client client-user write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $user = User::where('id', $user_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($user)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No user_id='.$user_id], 422);
            }
        }

        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->save();

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'message' => 'MFA has been disabled'])->getContent();
        } else {
            return response()->json(['pass' => true, 'message' => 'MFA has been disabled']);
        }
    }

    public function notificationList(Request $request)
    {
        if (! Auth::user()->can('company notification read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'fromdate' => ['date_format:Y-m-d H:i:s'],
            'todate' => ['date_format:Y-m-d H:i:s'],
            'offset' => ['integer'],
            'limit' => ['integer'],
            'order' => ['string', 'in:asc,desc'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $fromDate = $request->has('fromdate') ? $request->input('fromdate') : '2023-01-01 00:00:00';
        $toDate = $request->has('todate') ? $request->input('todate') : (Carbon::now())->toDateTimeString();
        $offset = $request->has('offset') ? intval($request->input('offset')) : 0;
        $limit = $request->has('limit') ? intval($request->input('limit')) : 100;
        $order = $request->has('order') ? $request->input('order') : 'desc';
        $unread = $request->has('unread') ? $request->input('unread') : false;

        $query = Auth::user()->notifications()->whereBetween('notifications.created_at', [$fromDate, $toDate])->orderBy('notifications.created_at', $order)->offset($offset)->limit($limit);
        //  $query = Notification::where('company_id',config('company.id'))->where('user_id',Auth::id())->whereBetween('created_at',[$fromDate,$toDate])->orderBy('created_at',$order)->offset($offset)->limit($limit);

        if ($unread) {
            $query->wherePivotNull('read_at');
        }

        $notifications = [];
        foreach ($query->get() as $notification) {
            $notifications[] = $notification->apiNotificationInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'notifications' => $notifications])->getContent();
        } else {
            return response()->json(['pass' => true, 'notifications' => $notifications]);
        }
    }

    public function notificationView($notification_id)
    {
        if (! Auth::user()->can('company notification read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $notification = Notification::find($notification_id);
        if (! $notification) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown notification_id='.$notification_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown notification_id='.$notification_id], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'notification' => $notification->apiNotificationInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'notification' => $notification->apiNotificationInfo()]);
        }
    }

    public function notificationRead($notification_id)
    {
        if (! Auth::user()->can('company notification write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $notification = Notification::find($notification_id);
        if (! $notification) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown notification_id='.$notification_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown notification_id='.$notification_id], 422);
            }
        }

        DB::table('notification_user')->where('user_id', Auth::id())->where('notification_id', $notification_id)->update(['read_at' => (Carbon::now())->toDateTimeString()]);

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'notification' => $notification->apiNotificationInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'notification' => $notification->apiNotificationInfo()]);
        }
    }

    public function notificationReadAll()
    {
        if (! Auth::user()->can('company notification write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        DB::table('notification_user')->where('user_id', Auth::id())->whereNull('read_at')->update(['read_at' => (Carbon::now())->toDateTimeString()]);

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function notificationDelete($notification_id)
    {
        if (! Auth::user()->can('company notification write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $notification = Notification::find($notification_id);
        if (! $notification) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown notification_id='.$notification_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown notification_id='.$notification_id], 422);
            }
        }

        DB::table('notification_user')->where('user_id', Auth::id())->where('notification_id', $notification_id)->delete();

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function notificationDeleteAll()
    {
        if (! Auth::user()->can('company notification write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        DB::table('notification_user')->where('user_id', Auth::id())->delete();

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function error(Request $request)
    {
        Log::info('AppAuthController::error', ['request' => $request->all()]);

        return response()->json(['pass' => true, 'message' => 'Logged']);
    }
}
