<?php

namespace App\Http\Controllers;

use App\Models\StripeSession;
use App\Models\PointEvent;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Stripe\Stripe;
use Stripe\Checkout\Session;
use Carbon\Carbon;

class VipController extends Controller
{
    protected $pointsService;

    public function __construct(PointsService $pointsService)
    {
        $this->pointsService = $pointsService;
        Stripe::setApiKey(env('STRIPE_SECRET'));
    }

    public function createStripeSession(Request $request)
    {
        $user = auth()->user();

        // Check if user is already VIP
        if ($user->isVip()) {
            return response()->json([
                'success' => false,
                'message' => 'User is already VIP'
            ], 409);
        }

        // Check if Stripe is properly configured
        $stripeSecret = env('STRIPE_SECRET');
        if (!$stripeSecret || $stripeSecret === 'sk_test_' || strlen($stripeSecret) < 20) {
            // Return mock response for testing when Stripe is not configured
            $mockSessionId = 'sess_test_' . time() . '_' . $user->id;
            
            // Store mock session for tracking
            StripeSession::create([
                'user_id' => $user->id,
                'session_id' => $mockSessionId,
                'status' => 'pending',
                'amount' => 9.99,
                'meta' => [
                    'type' => 'vip_subscription',
                    'checkout_url' => 'https://mock-stripe-checkout.test',
                    'is_mock' => true
                ]
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'checkout_url' => 'https://mock-stripe-checkout.test',
                    'session_id' => $mockSessionId,
                    'is_test_mode' => true,
                    'message' => 'Mock VIP upgrade session created (Stripe not configured)'
                ]
            ]);
        }

        try {
            $session = Session::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => 'GlamJury VIP Membership',
                            'description' => 'Monthly VIP access with exclusive features'
                        ],
                        'unit_amount' => 999, // $9.99
                        'recurring' => [
                            'interval' => 'month',
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'subscription',
                'success_url' => env('APP_URL') . '/vip/success',
                'cancel_url' => env('APP_URL') . '/vip/cancel',
                'metadata' => [
                    'user_id' => $user->id,
                    'type' => 'vip_subscription'
                ]
            ]);

            // Store session for tracking
            StripeSession::create([
                'user_id' => $user->id,
                'session_id' => $session->id,
                'status' => 'pending',
                'amount' => 9.99,
                'meta' => [
                    'type' => 'vip_subscription',
                    'checkout_url' => $session->url
                ]
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'checkout_url' => $session->url,
                    'session_id' => $session->id
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create checkout session: ' . $e->getMessage()
            ], 500);
        }
    }

    public function handleWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sig_header = $request->header('Stripe-Signature');
        $endpoint_secret = env('STRIPE_WEBHOOK_SECRET');

        try {
            $event = \Stripe\Webhook::constructEvent($payload, $sig_header, $endpoint_secret);
        } catch (\UnexpectedValueException $e) {
            return response('Invalid payload', 400);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            return response('Invalid signature', 400);
        }

        // Handle the event
        switch ($event->type) {
            case 'checkout.session.completed':
                $session = $event->data->object;
                $this->handleSuccessfulPayment($session);
                break;
            
            case 'invoice.payment_succeeded':
                $invoice = $event->data->object;
                $this->handleSubscriptionRenewal($invoice);
                break;

            case 'customer.subscription.deleted':
                $subscription = $event->data->object;
                $this->handleSubscriptionCancellation($subscription);
                break;

            default:
                \Log::info('Received unknown event type: ' . $event->type);
        }

        return response('Success', 200);
    }

    /**
     * Test endpoint to simulate VIP upgrade completion (for testing only)
     */
    public function mockUpgradeComplete(Request $request)
    {
        $user = auth()->user();
        
        if ($user->isVip()) {
            return response()->json([
                'success' => false,
                'message' => 'User is already VIP'
            ], 409);
        }

        try {
            // Update user to VIP status
            $user->update([
                'role' => 'vip',
                'vip_until' => Carbon::now()->addMonth()
            ]);

            // Award VIP signup points
            $this->pointsService->awardPoints($user, PointEvent::ACTION_VIP_SIGNUP, [
                'test_upgrade' => true,
                'timestamp' => Carbon::now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'VIP upgrade completed successfully (test mode)',
                'data' => [
                    'user_role' => $user->role,
                    'vip_until' => $user->vip_until,
                    'points_awarded' => PointEvent::getPointsForAction(PointEvent::ACTION_VIP_SIGNUP),
                    'is_test_mode' => true
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete VIP upgrade: ' . $e->getMessage()
            ], 500);
        }
    }

    protected function handleSuccessfulPayment($session)
    {
        $userId = $session->metadata->user_id ?? null;
        
        if (!$userId) {
            \Log::error('No user_id in Stripe session metadata');
            return;
        }

        try {
            $user = \App\Models\User::findOrFail($userId);
            
            // Update user to VIP status
            $user->update([
                'role' => 'vip',
                'vip_until' => Carbon::now()->addMonth()
            ]);

            // Update Stripe session status
            StripeSession::where('session_id', $session->id)
                ->update(['status' => 'completed']);

            // Award VIP signup points
            $this->pointsService->awardPoints($user, PointEvent::ACTION_VIP_SIGNUP, [
                'stripe_session_id' => $session->id
            ]);

            \Log::info("User {$userId} upgraded to VIP successfully");

        } catch (\Exception $e) {
            \Log::error("Failed to process VIP upgrade for user {$userId}: " . $e->getMessage());
        }
    }

    protected function handleSubscriptionRenewal($invoice)
    {
        // Handle monthly renewal
        $customerId = $invoice->customer;
        
        // Find user by customer ID and extend VIP
        // Implementation depends on how you store Stripe customer IDs
        \Log::info("Subscription renewed for customer: {$customerId}");
    }

    protected function handleSubscriptionCancellation($subscription)
    {
        // Handle subscription cancellation
        $customerId = $subscription->customer;
        
        // Find user and update VIP status
        \Log::info("Subscription cancelled for customer: {$customerId}");
    }
}
