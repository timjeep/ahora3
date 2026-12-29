<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactRequest;
use App\Mail\Contact;
use App\Mail\FeedbackReportMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;
use Inertia\Response;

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

    public function show(Request $request): Response
    {
        return Inertia::render('policies/Contact', [
            'sent' => $request->session()->pull('contact_sent', false),
            'recaptchaSiteKey' => config('services.google.recaptcha_sitekey'),
        ]);
    }

    public function send(StoreContactRequest $request): RedirectResponse
    {
        $user = $request->user();
        $name = $user?->name ?? $request->string('name')->toString();
        $email = $user?->email ?? $request->string('email')->toString();

        $message = new Contact(
            $name,
            $email,
            $request->string('subject')->toString(),
            $request->string('details')->toString(),
        );

        $pending = Mail::to(config('mail.contact.to'));
        $copy = config('mail.contact.cc');

        if (is_string($copy) && $copy !== '' && $copy !== config('mail.contact.to')) {
            $pending->cc($copy);
        }

        $pending->send($message);

        return to_route('policies.contact')->with('contact_sent', true);
    }
}
