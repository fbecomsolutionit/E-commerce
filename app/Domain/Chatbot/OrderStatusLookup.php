<?php

namespace App\Domain\Chatbot;

use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Support\Phone;

/**
 * "আমার অর্ডারটা কোথায়?" — look up an order + courier status from a chat
 * message that contains an order number (like HS-7K3M9Q2X).
 *
 * Privacy first: an order number alone never opens an order. The order is
 * only shown when the phone on the conversation matches the phone the order
 * was placed with. When the chat has no phone yet, the customer is asked
 * for the order phone number (one step), and that answer is checked against
 * the same order — never against a different one. This mirrors the website's
 * track-order page, which also needs order number + phone.
 */
class OrderStatusLookup
{
    private const NUMBER_PATTERN = '/\b([A-Z]{2,4}-[A-Z0-9]{8})\b/i';

    /** Returns the Bengali answer, or null when this message is not an order-status question. */
    public static function tryAnswer(string $message, ChatbotConversation $conversation): ?string
    {
        $data = $conversation->state_data ?? [];

        // Step 2: the customer just gave a phone number for a pending lookup.
        if (! empty($data['track_pending'])) {
            return self::answerWithPhone($data['track_pending'], $message, $conversation);
        }

        if (! preg_match(self::NUMBER_PATTERN, mb_strtoupper($message), $m)) {
            return null;
        }
        $number = strtoupper($m[1]);

        $order = Order::query()->where('order_number', $number)->first();
        if (! $order) {
            return 'দুঃখিত, '.$number.' নম্বরে কোনো অর্ডার পেলাম না। নম্বরটি আরেকবার দেখে পাঠান।';
        }

        $phone = Phone::normalize($conversation->customer_phone) ?? '';
        if ($phone === '') {
            $conversation->update(['state_data' => array_merge($data, ['track_pending' => $number])]);

            return 'অর্ডারটি পেয়েছি — নিশ্চিত করতে অর্ডার করার সময় যে মোবাইল নম্বরটি দিয়েছিলেন, সেটি পাঠান।';
        }

        return self::answerWithPhone($number, $conversation->customer_phone, $conversation);
    }

    private static function answerWithPhone(string $number, string $givenPhone, ChatbotConversation $conversation): ?string
    {
        $order = Order::query()->where('order_number', $number)->first();
        if (! $order) {
            return null;
        }
        $data = $conversation->state_data ?? [];
        if (! empty($data['track_pending'])) {
            unset($data['track_pending']);
            $conversation->update(['state_data' => $data]);
        }

        if (Phone::normalize($givenPhone) !== Phone::normalize($order->shipping_phone)) {
            return 'এই অর্ডারটি ওই মোবাইল নম্বরের সাথে মিলছে না। অর্ডার করার সময় যে নম্বরটি দিয়েছিলেন, সেটি দিয়ে আবার চেষ্টা করুন।';
        }

        return self::describe($order);
    }

    public static function describe(Order $order): string
    {
        $status = self::statusLabel($order->status);
        $lines = ['অর্ডার '.$order->order_number.': '.$status.'।'];

        $shipment = $order->shipments()->latest('id')->first();
        if ($shipment) {
            $courierLine = 'কুরিয়ার: '.$shipment->courier;
            if ($shipment->tracking_code) {
                $courierLine .= ' (ট্র্যাকিং: '.$shipment->tracking_code.')';
            }
            $lines[] = $courierLine;
        }

        $lines[] = match ($order->status) {
            OrderStatus::Delivered => 'পার্সেলটি ডেলিভারি হয়ে গেছে। ধন্যবাদ!',
            OrderStatus::Shipped => 'পার্সেলটি কুরিয়ারের কাছে আছে — শীঘ্রই পৌঁছে যাবে।',
            OrderStatus::Cancelled => 'অর্ডারটি বাতিল হয়েছে। নতুন করে অর্ডার করতে চাইলে জানান।',
            default => 'আর কিছু জানতে চাইলে লিখুন।',
        };

        return implode("\n", $lines);
    }

    private static function statusLabel(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Pending => 'নতুন অর্ডার — নিশ্চিতকরণের অপেক্ষায়',
            OrderStatus::PaymentPending => 'পেমেন্টের অপেক্ষায়',
            OrderStatus::PreOrder => 'প্রি-অর্ডার',
            OrderStatus::NoAnswer => 'ফোন ধরা যায়নি',
            OrderStatus::OnHold => 'আপাতত স্থগিত আছে',
            OrderStatus::Scheduled => 'নির্দিষ্ট তারিখে পাঠানো হবে',
            OrderStatus::Confirmed => 'নিশ্চিত হয়েছে',
            OrderStatus::Processing => 'প্রস্তুত হচ্ছে',
            OrderStatus::ReadyToShip => 'প্যাক করা হয়েছে — কুরিয়ারে যাচ্ছে',
            OrderStatus::Shipped => 'কুরিয়ারে পাঠানো হয়েছে',
            OrderStatus::FailedDelivery => 'ডেলিভারি চেষ্টা ব্যর্থ হয়েছে',
            OrderStatus::Delivered => 'ডেলিভারি হয়েছে',
            OrderStatus::PartialDelivered => 'আংশিক ডেলিভারি হয়েছে',
            OrderStatus::Returning => 'ফেরত আসছে',
            OrderStatus::Returned => 'ফেরত এসেছে',
            OrderStatus::Cancelled => 'বাতিল হয়েছে',
            OrderStatus::Duplicate => 'ডুপ্লিকেট অর্ডার',
            OrderStatus::Fraud => 'সন্দেহজনক অর্ডার — যাচাই চলছে',
        };
    }
}
