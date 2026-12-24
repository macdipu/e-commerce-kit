<?php

namespace Database\Seeders;

use App\Domain\Content\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Starter information pages (original templates). Runs on every install, also in
 * production; only creates pages whose slug does not exist yet, so edits are kept.
 * {shop_name}, {phone}, {email}, {address} are filled in from Business settings.
 * These are templates, not legal advice: the owner should review them.
 */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $bn = str_starts_with((string) config('app.locale'), 'bn');

        foreach ($bn ? $this->bangla() : $this->english() as $i => [$slug, $title, $group, $body]) {
            Page::query()->firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'body' => $body,
                'footer_group' => $group,
                'position' => $i,
                'is_published' => true,
            ]);
        }
    }

    /** @return list<array{string, string, string|null, string}> */
    private function bangla(): array
    {
        return [
            ['about', 'আমাদের সম্পর্কে', 'help', '<p>{shop_name} একটি অনলাইন দোকান। আমরা যত্ন করে বাছাই করা পণ্য সারা বাংলাদেশে ক্যাশ অন ডেলিভারিতে পৌঁছে দিই।</p><h3>আমাদের প্রতিশ্রুতি</h3><ul><li>পণ্যের সঠিক ছবি ও বিবরণ</li><li>হাতে পেয়ে দেখে টাকা দেওয়ার সুযোগ</li><li>সমস্যা হলে দ্রুত সমাধান</li></ul>'],
            ['contact', 'যোগাযোগ', 'help', '<p>যেকোনো প্রশ্ন বা অর্ডারের জন্য আমাদের সাথে যোগাযোগ করুন।</p><ul><li>ফোন: {phone}</li><li>ইমেইল: {email}</li><li>ঠিকানা: {address}</li></ul><p>সাধারণত প্রতিদিন সকাল ১০টা থেকে রাত ৮টা পর্যন্ত আমরা ফোন ধরি।</p>'],
            ['faq', 'সাধারণ প্রশ্ন', 'help', '<h3>কীভাবে অর্ডার করব?</h3><p>পণ্য বেছে “এখনই কিনুন” চাপুন, নাম, মোবাইল নম্বর ও ঠিকানা দিন। আমরা ফোন করে অর্ডার নিশ্চিত করব।</p><h3>ডেলিভারি চার্জ কত?</h3><p>চেকআউট পেজে আপনার জেলা বেছে নিলেই চার্জ দেখা যাবে।</p><h3>টাকা কখন দেব?</h3><p>পণ্য হাতে পেয়ে ডেলিভারি কর্মীকে টাকা দেবেন। কিছু অর্ডারে অগ্রিম ডেলিভারি চার্জ লাগতে পারে।</p><h3>অর্ডার কোথায় আছে কীভাবে জানব?</h3><p>“অর্ডার ট্র্যাক করুন” পেজে অর্ডার নম্বর ও মোবাইল নম্বর দিন।</p>'],
            ['delivery-information', 'ডেলিভারি তথ্য', 'policies', '<p>আমরা সারা বাংলাদেশে কুরিয়ারের মাধ্যমে ডেলিভারি দিই।</p><ul><li>ঢাকার ভেতরে সাধারণত ১–২ দিন</li><li>ঢাকার বাইরে সাধারণত ২–৪ দিন</li></ul><p>প্রাকৃতিক দুর্যোগ, হরতাল বা ছুটির সময় দেরি হতে পারে। পার্সেল নেওয়ার আগে বাইরে থেকে দেখে নিন।</p>'],
            ['return-policy', 'রিটার্ন নীতি', 'policies', '<p>ভুল, ক্ষতিগ্রস্ত বা মেয়াদোত্তীর্ণ পণ্য পেলে ডেলিভারির ৩ দিনের মধ্যে {phone} নম্বরে জানান। পণ্যের ছবি ও অর্ডার নম্বর সাথে রাখুন।</p><ul><li>পণ্য অব্যবহৃত ও মূল প্যাকেটে থাকতে হবে।</li><li>খাদ্যপণ্য খোলার পর ফেরত নেওয়া হয় না, তবে মান নিয়ে সমস্যা থাকলে আমরা দেখব।</li></ul>'],
            ['refund-policy', 'রিফান্ড নীতি', 'policies', '<p>রিটার্ন গ্রহণের পর অথবা অগ্রিম পরিশোধিত অর্ডার বাতিল হলে আমরা টাকা ফেরত দিই।</p><ul><li>বিকাশ/নগদে পরিশোধ করলে একই নম্বরে ফেরত দেওয়া হয়।</li><li>সাধারণত ৩–৭ কর্মদিবস লাগে।</li></ul>'],
            ['privacy-policy', 'গোপনীয়তা নীতি', 'policies', '<p>{shop_name} আপনার তথ্য শুধু অর্ডার ডেলিভারি ও সেবার মান উন্নয়নে ব্যবহার করে।</p><h3>কী তথ্য রাখি</h3><p>নাম, মোবাইল নম্বর, ঠিকানা ও অর্ডারের বিবরণ।</p><h3>কার সাথে শেয়ার করি</h3><p>শুধু ডেলিভারির জন্য কুরিয়ার প্রতিষ্ঠান, অর্ডারের SMS-এর জন্য SMS সেবাদাতা এবং অনলাইন পেমেন্টের জন্য পেমেন্ট প্রতিষ্ঠান। আমরা তথ্য বিক্রি করি না।</p><h3>কুকি ও বিজ্ঞাপন</h3><p>বিজ্ঞাপনের ফলাফল মাপতে আমরা কুকি ও বিজ্ঞাপন প্ল্যাটফর্মের পিক্সেল ব্যবহার করতে পারি।</p><p>তথ্য মুছে ফেলতে চাইলে {phone} নম্বরে যোগাযোগ করুন।</p>'],
            ['terms', 'শর্তাবলি', 'policies', '<p>এই ওয়েবসাইট থেকে অর্ডার করলে আপনি নিচের শর্তগুলো মেনে নিচ্ছেন।</p><ul><li>পণ্যের দাম ও স্টক যেকোনো সময় পরিবর্তন হতে পারে; অর্ডারের সময়ের দামই প্রযোজ্য।</li><li>ভুয়া বা বারবার গ্রহণ না করা অর্ডারের ক্ষেত্রে আমরা অগ্রিম পেমেন্ট চাইতে বা অর্ডার বাতিল করতে পারি।</li><li>রিটার্ন ও রিফান্ড আমাদের রিটার্ন ও রিফান্ড নীতি অনুযায়ী হবে।</li></ul>'],
        ];
    }

    /** @return list<array{string, string, string|null, string}> */
    private function english(): array
    {
        return [
            ['about', 'About us', 'help', '<p>{shop_name} is an online shop. We deliver carefully selected products to your door, with cash on delivery or secure online payment.</p><h3>Our promise</h3><ul><li>Honest photos and descriptions</li><li>Check the product before you pay</li><li>Quick help if something is wrong</li></ul>'],
            ['contact', 'Contact us', 'help', '<p>Questions or orders? Get in touch.</p><ul><li>Phone: {phone}</li><li>Email: {email}</li><li>Address: {address}</li></ul><p>We usually answer calls every day from 10 am to 8 pm.</p>'],
            ['faq', 'FAQ', 'help', '<h3>How do I order?</h3><p>Choose a product, tap "Buy now", and enter your name, phone number and address. We call to confirm.</p><h3>What does delivery cost?</h3><p>Pick your delivery area at checkout to see the charge.</p><h3>When do I pay?</h3><p>Pay the delivery person when you receive the parcel, or pay online at checkout. Some orders need the delivery charge in advance.</p><h3>Where is my order?</h3><p>Use the "Track your order" page with your order number and phone number.</p>'],
            ['delivery-information', 'Delivery information', 'policies', '<p>We deliver to serviceable delivery areas through couriers.</p><ul><li>Standard delivery: usually 1-2 days</li><li>Outer areas: usually 2-4 days</li></ul><p>Bad weather or holidays can cause delays. Check the parcel from outside before accepting it.</p>'],
            ['return-policy', 'Return policy', 'policies', '<p>If you receive a wrong or damaged product, tell us at {phone} within 3 days of delivery with photos and your order number.</p><ul><li>Products must be unused and in the original packaging.</li><li>If you find a quality problem after opening the pack, call us and we will look into it.</li></ul>'],
            ['refund-policy', 'Refund policy', 'policies', '<p>We refund after an accepted return, or when a prepaid order is cancelled.</p><ul><li>Online payments are refunded to the original payment method.</li><li>Refunds usually take 3-7 working days.</li></ul>'],
            ['privacy-policy', 'Privacy policy', 'policies', '<p>{shop_name} uses your information only to deliver orders and improve our service.</p><h3>What we keep</h3><p>Name, mobile number, address and order details.</p><h3>Who we share it with</h3><p>Only couriers (for delivery), our SMS provider (order messages) and payment companies (online payments). We never sell your data.</p><h3>Cookies and ads</h3><p>We may use cookies and advertising pixels to measure our ads.</p><p>To delete your data, contact {phone}.</p>'],
            ['terms', 'Terms & conditions', 'policies', '<p>By ordering from this website you accept these terms.</p><ul><li>Prices and stock can change at any time; the price at the time of your order applies.</li><li>For fake or repeatedly refused orders we may ask for advance payment or cancel the order.</li><li>Returns and refunds follow our return and refund policies.</li></ul>'],
        ];
    }
}
