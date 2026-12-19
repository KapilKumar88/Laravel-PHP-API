<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ForgotPasswordApiRequest;
use Illuminate\Support\Facades\Password;

/**
 * @group Authentication
 */
class ForgotPasswordController extends Controller
{
    /**
     * Forgot Password
     * 
     * This api endpoint help the user to reset password
     * by sending the link to user email
     * @responseFile status=200 scenario="Success" responses/auth/forgot-password/success.json
     * @responseFile status=422 scenario="Validation error" responses/auth/forgot-password/validation-error.json
     * @responseFile status=500 scenario="Internal server error" responses/common/internal-server-error.json
     * @unauthenticated
     * @bodyParam email string required Must be a valid email address, up to 255 characters. Example: someone@example.com
     *
     * @param App\Http\Requests\Api\V1\ForgotPasswordRequest $request
     * @return \Illuminate\Http\Response
     */
    public function __invoke(ForgotPasswordApiRequest $request)
    {
        try {
            $email = $request->only('email');

            // Send after responding, so the response time does not reveal whether the account exists.
            defer(fn () => Password::sendResetLink($email));

            return $this->sendResponse('If that email address is registered, we have sent it a password reset link.');
        } catch (\Throwable $th) {
            return $this->sendInternalError([
                                'class' => __CLASS__,
                                'function' => __FUNCTION__,
                                'message' => $th->getMessage()
                            ]);
        }
    }
}
