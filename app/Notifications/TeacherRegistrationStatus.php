<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Email thông báo cho giáo viên tự đăng ký (không chứa OTP):
 *  - pending  : đã nhận đơn, Manager đang duyệt
 *  - approved : tài khoản đã được duyệt, có thể đăng nhập
 *  - rejected : đơn bị từ chối (kèm lý do), có thể đăng ký lại
 */
class TeacherRegistrationStatus extends Notification
{
    use Queueable;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    private $type;
    private $reason;

    public function __construct(string $type, ?string $reason = null)
    {
        $this->type = $type;
        $this->reason = $reason;
    }

    /**
     * Gửi email, không để lỗi SMTP làm hỏng luồng đăng ký / duyệt.
     *
     * @param \App\User $user
     */
    public static function sendTo($user, string $type, ?string $reason = null): bool
    {
        if (empty($user) || empty($user->email)) {
            return false;
        }

        try {
            $user->notify(new self($type, $reason));
        } catch (\Throwable $exception) {
            Log::error('Send teacher registration email failed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'type' => $type,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * @param \App\User $notifiable
     */
    public function toMail($notifiable)
    {
        $generalSettings = getGeneralSettings();
        $isEnglish = mb_strtolower(app()->getLocale()) === 'en';
        $siteName = !empty($generalSettings['site_name']) ? $generalSettings['site_name'] : 'EDTIKA';

        $subjects = $isEnglish ? [
            self::PENDING => "We have received your teacher registration – {$siteName}",
            self::APPROVED => "Your {$siteName} teacher account has been approved",
            self::REJECTED => "Update on your {$siteName} teacher registration",
        ] : [
            self::PENDING => "{$siteName} đã nhận đơn đăng ký giáo viên của bạn",
            self::APPROVED => "Tài khoản giáo viên {$siteName} của bạn đã được duyệt",
            self::REJECTED => "Kết quả đăng ký tài khoản giáo viên {$siteName}",
        ];

        return (new MailMessage)
            ->subject($subjects[$this->type] ?? $subjects[self::PENDING])
            ->from(!empty($generalSettings['site_email']) ? $generalSettings['site_email'] : env('MAIL_FROM_ADDRESS'), env('MAIL_FROM_NAME'))
            ->view('design_1.web.emails.teacher_registration_status', [
                'type' => $this->type,
                'reason' => $this->reason,
                'isEnglish' => $isEnglish,
                'fullName' => $notifiable->full_name,
                'email' => $notifiable->email,
                'siteName' => $siteName,
                'loginUrl' => url('/login'),
                'registerUrl' => url('/'),
                // Ảnh nhúng CID giống email OTP (xem register_otp.blade.php)
                'logoPath' => public_path('assets/design_1/img/emails/edtika-logo.png'),
                'mascotPath' => public_path('assets/design_1/img/emails/edtika-otp-mascot.jpg'),
                'logoUrl' => asset('assets/design_1/img/emails/edtika-logo.png'),
                'mascotUrl' => asset('assets/design_1/img/emails/edtika-otp-mascot.jpg'),
            ]);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
