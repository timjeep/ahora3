<?php

namespace App\Http\Controllers;

use App\Mail\Contact;
use App\Mail\FeedbackReportMail;
use App\Rules\RecaptchaRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;

class FeedbackController extends Controller
{
    /**
     * Store feedback report and send to Jira via email
     *
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        $request->validate([
            'description' => 'required|string|max:5000',
            'page_url' => 'required|url|max:2048',
            'additional_details' => 'nullable|string|max:5000',
            'screenshot' => ['nullable', File::types(['png', 'jpg', 'jpeg', 'gif', 'webp'])->max(10240)], // 10MB max
            'image' => ['nullable', File::types(['png', 'jpg', 'jpeg', 'gif', 'webp'])->max(10240)], // 10MB max
        ]);

        try {
            $user = Auth::user();
            $modelable = $user->currentModelable(); // Can be null

            $jiraEmail = config('services.jira.feedback_email');

            if (! $jiraEmail) {
                Log::error('FeedbackController: JIRA_FEEDBACK_EMAIL not configured');

                return response()->json([
                    'message' => 'Feedback service is not configured. Please contact support.',
                ], 500);
            }

            // Create email with attachments
            $mail = new FeedbackReportMail(
                $user,
                $modelable,
                $request->page_url,
                $request->description,
                $request->additional_details
            );

            // Attach screenshot if provided
            if ($request->hasFile('screenshot')) {
                $screenshot = $request->file('screenshot');
                $mail->attach($screenshot->getRealPath(), [
                    'as' => 'screenshot.'.$screenshot->getClientOriginalExtension(),
                    'mime' => $screenshot->getMimeType(),
                ]);
            }

            // Attach uploaded image if provided
            if ($request->hasFile('image')) {
                $image = $request->file('image');
                $mail->attach($image->getRealPath(), [
                    'as' => 'uploaded-image.'.$image->getClientOriginalExtension(),
                    'mime' => $image->getMimeType(),
                ]);
            }

            // Send email to Jira
            Mail::to($jiraEmail)->send($mail);

            Log::info('Feedback report sent to Jira', [
                'user_id' => $user->id,
                'page_url' => $request->page_url,
            ]);

            return response()->json([
                'message' => 'Feedback submitted successfully!',
            ], 200);

        } catch (\Exception $e) {
            Log::error('Error submitting feedback', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Failed to submit feedback. Please try again later.',
            ], 500);
        }
    }

    public function contact(Request $request)
    {
        if ($request->isMethod('post')) {
            if (Auth::id()) {
                $validate = [
                    'grecaptcha_response' => ['required', new RecaptchaRule],
                    'subject' => 'required',
                    'details' => 'required',
                ];

            } else {
                $validate = [
                    'grecaptcha_response' => ['required', new RecaptchaRule],
                    'name' => 'required',
                    'email' => 'required|email',
                    'subject' => 'required',
                    'details' => 'required',
                ];
            }

            $request->validate($validate);

            if (Auth::id()) {
                $user = Auth::user();
                $name = $user->name;
                $email = $user->email;
            } else {
                $name = $request->input('name');
                $email = $request->input('email');
            }
            $subject = $request->input('subject');
            $details = $request->input('details');

            if (config('app.env') == 'production') {
                $to = 'tim@eledii.com';
                $cc = 'tmurphy@tech2tel.com';
            } else {
                $to = 'tim@eledii.com';
                $cc = 'tmurphy@tech2tel.com';
            }
            Mail::to($to)->cc($cc)->send(new Contact($name, $email, null, $subject, $details, false)); //

            return Inertia::render('policies/Contact', ['sent' => true]);

        } else {
            return Inertia::render('policies/Contact', ['sent' => false, 'recaptcha_sitekey' => config('services.google.recaptcha_sitekey')]);
        }
    }
}
