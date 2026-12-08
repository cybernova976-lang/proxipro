<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AccountSecurityActivity;
use App\Support\UserLoginHistory;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords {
        sendResetResponse as protected brokerSuccessResponse;
        sendResetFailedResponse as protected brokerFailureResponse;
    }

    protected function sendResetResponse(Request $request, $response)
    {
        $user = $this->guard()->user();
        $method = AccountSecurityActivity::resetMethod($request, true);
        AccountSecurityActivity::record('reset', $method, 'success', $user->id);
        UserLoginHistory::record($user, 'reset_'.$method);

        return $this->brokerSuccessResponse($request, $response);
    }

    protected function sendResetFailedResponse(Request $request, $response)
    {
        AccountSecurityActivity::record('reset', AccountSecurityActivity::resetMethod($request, false),
            $response === Password::INVALID_USER ? 'unknown' : 'invalid', email: $request->input('email'));

        return $this->brokerFailureResponse($request, $response);
    }

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/feed';

    protected function rules()
    {
        return [
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', \Illuminate\Validation\Rules\Password::defaults()],
            'password_confirmation' => ['required', 'same:password'],
        ];
    }

    protected function validationErrorMessages()
    {
        return [
            'password_confirmation.required' => 'Veuillez confirmer votre nouveau mot de passe.',
            'password_confirmation.same' => 'La confirmation doit être identique au nouveau mot de passe.',
        ];
    }
}
