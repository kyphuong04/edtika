@php
    // Nội dung theo từng trạng thái: pending (đang duyệt) / approved (đã duyệt) / rejected (từ chối)
    $copy = $isEnglish ? [
        'pending' => [
            'title' => 'Registration received',
            'preheader' => 'Your teacher registration is being reviewed by our team.',
            'intro' => "Thank you for registering as a teacher at {$siteName}. Our managers are reviewing your registration.",
            'box' => 'You will receive another email as soon as your account is approved. You cannot sign in until then.',
            'badge' => 'Under review',
        ],
        'approved' => [
            'title' => 'Your account is ready',
            'preheader' => "Your {$siteName} teacher account has been approved.",
            'intro' => "Great news! Your teacher account at {$siteName} has been approved.",
            'box' => 'You can now sign in with the email and password you registered with.',
            'badge' => 'Approved',
            'cta' => 'Sign in now',
        ],
        'rejected' => [
            'title' => 'Registration not approved',
            'preheader' => 'Your teacher registration was not approved.',
            'intro' => "Thank you for your interest in teaching at {$siteName}. Unfortunately, your registration has not been approved this time.",
            'box' => 'You may register again with this email address once the issue below has been addressed.',
            'badge' => 'Not approved',
            'cta' => 'Register again',
        ],
    ] : [
        'pending' => [
            'title' => 'Đã nhận đơn đăng ký',
            'preheader' => 'Đơn đăng ký giáo viên của bạn đang được duyệt.',
            'intro' => "Cảm ơn bạn đã đăng ký trở thành giáo viên tại {$siteName}. Đơn đăng ký của bạn đang được Ban quản lý xem xét.",
            'box' => 'Bạn sẽ nhận được email thông báo ngay khi tài khoản được duyệt. Trong thời gian chờ, bạn chưa thể đăng nhập.',
            'badge' => 'Đang chờ duyệt',
        ],
        'approved' => [
            'title' => 'Tạo tài khoản thành công',
            'preheader' => "Tài khoản giáo viên {$siteName} của bạn đã được duyệt.",
            'intro' => "Chúc mừng! Tài khoản giáo viên của bạn tại {$siteName} đã được duyệt thành công.",
            'box' => 'Bây giờ bạn có thể đăng nhập bằng email và mật khẩu đã dùng khi đăng ký.',
            'badge' => 'Đã duyệt',
            'cta' => 'Đăng nhập ngay',
        ],
        'rejected' => [
            'title' => 'Đơn đăng ký chưa được duyệt',
            'preheader' => 'Đơn đăng ký giáo viên của bạn chưa được duyệt.',
            'intro' => "Cảm ơn bạn đã quan tâm tới việc giảng dạy tại {$siteName}. Rất tiếc, đơn đăng ký giáo viên của bạn chưa được duyệt lần này.",
            'box' => 'Bạn có thể đăng ký lại bằng chính email này sau khi đã điều chỉnh theo lý do bên dưới.',
            'badge' => 'Chưa được duyệt',
            'cta' => 'Đăng ký lại',
        ],
    ];

    $c = $copy[$type] ?? $copy['pending'];
    $badgeColors = [
        'pending' => ['#FFF4DB', '#8A5A00'],
        'approved' => ['#E4F7EC', '#16794A'],
        'rejected' => ['#FDE8E8', '#B42318'],
    ][$type] ?? ['#FFF4DB', '#8A5A00'];
    $ctaUrl = $type === 'approved' ? $loginUrl : ($type === 'rejected' ? $registerUrl : null);

    $canEmbed = isset($message) && is_object($message) && method_exists($message, 'embed');
    $logoSrc = ($canEmbed && !empty($logoPath) && is_file($logoPath)) ? $message->embed($logoPath) : $logoUrl;
    $mascotSrc = ($canEmbed && !empty($mascotPath) && is_file($mascotPath)) ? $message->embed($mascotPath) : $mascotUrl;
@endphp
<!DOCTYPE html>
<html lang="{{ $isEnglish ? 'en' : 'vi' }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $c['title'] }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style type="text/css">
        body, table, td, p, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        table { border-collapse: collapse; }
        .rounded { border-collapse: separate !important; }
        img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; display: block; }
        body { margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #F1EEFB; }

        @media screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .card-pad { padding: 28px 22px !important; }
            .col-text { display: block !important; width: 100% !important; }
            .col-img { display: block !important; width: 100% !important; text-align: center !important; padding-top: 8px !important; }
            .col-img img { margin: 0 auto !important; width: 170px !important; height: auto !important; }
            .title { font-size: 28px !important; line-height: 36px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#F1EEFB;">

<div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#F1EEFB; opacity:0;">
    {{ $c['preheader'] }}
</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F1EEFB;">
    <tr>
        <td align="center" style="padding:32px 12px;">

            <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0"
                   style="width:600px; max-width:600px; background-color:#FFFFFF; border:1px solid #E4DCF7; border-radius:28px;">
                <tr>
                    <td class="card-pad" style="padding:40px 40px 32px; font-family:'Be Vietnam Pro','Segoe UI',Roboto,Helvetica,Arial,sans-serif;">

                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td class="col-text" valign="top" width="60%" style="width:60%; vertical-align:top; padding-right:12px;">
                                    <img src="{{ $logoSrc }}" width="96" alt="EDTIKA"
                                         style="width:96px; height:auto; margin-bottom:24px; color:#3F0687; font-size:22px; font-weight:800;">

                                    {{-- nhãn trạng thái --}}
                                    <table role="presentation" class="rounded" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate; margin-bottom:14px;">
                                        <tr>
                                            <td style="background-color:{{ $badgeColors[0] }}; color:{{ $badgeColors[1] }}; border-radius:999px; padding:6px 14px; font-size:13px; line-height:18px; font-weight:700;">
                                                {{ $c['badge'] }}
                                            </td>
                                        </tr>
                                    </table>

                                    <h1 class="title" style="margin:0; font-size:32px; line-height:40px; font-weight:800; color:#3F0687; letter-spacing:-0.5px;">
                                        {{ $c['title'] }}
                                    </h1>

                                    <table role="presentation" class="rounded" cellpadding="0" cellspacing="0" border="0" style="margin:18px 0 24px; border-collapse:separate;">
                                        <tr>
                                            <td width="44" height="4" style="width:44px; height:4px; background-color:#3F0687; border-radius:4px; font-size:0; line-height:0;">&nbsp;</td>
                                            <td width="36" height="4" style="width:36px; height:4px; background-color:#D6CCF5; border-radius:4px; font-size:0; line-height:0;">&nbsp;</td>
                                        </tr>
                                    </table>

                                    <p style="margin:0 0 14px; font-size:17px; line-height:26px; color:#23202D;">
                                        {{ $isEnglish ? 'Hello' : 'Xin chào' }}
                                        <strong style="color:#3F0687; font-weight:800;">{{ $fullName ?: $email }}</strong>,
                                    </p>

                                    <p style="margin:0; font-size:15px; line-height:25px; color:#3A3745;">
                                        {{ $c['intro'] }}
                                    </p>
                                </td>
                                <td class="col-img" valign="top" width="40%" style="width:40%; vertical-align:top; text-align:right;">
                                    <img src="{{ $mascotSrc }}" width="200" alt=""
                                         style="width:200px; max-width:100%; height:auto; margin-left:auto; border-radius:24px;">
                                </td>
                            </tr>
                        </table>

                        {{-- Hộp thông tin --}}
                        <table role="presentation" class="rounded" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px; border-collapse:separate;">
                            <tr>
                                <td style="background-color:#F6F3FD; border:1px solid #ECE6FA; border-radius:22px; padding:22px 24px;">
                                    <p style="margin:0; font-size:15px; line-height:24px; color:#23202D;">{{ $c['box'] }}</p>

                                    <p style="margin:12px 0 0; font-size:14px; line-height:22px; color:#5B5770;">
                                        {{ $isEnglish ? 'Account email:' : 'Email tài khoản:' }}
                                        <strong style="color:#3F0687;">{{ $email }}</strong>
                                    </p>

                                    @if($type === 'rejected' && !empty($reason))
                                        <p style="margin:12px 0 0; font-size:14px; line-height:22px; color:#5B5770;">
                                            {{ $isEnglish ? 'Reason:' : 'Lý do:' }}
                                        </p>
                                        <p style="margin:4px 0 0; font-size:15px; line-height:24px; color:#23202D; white-space:pre-line;">{{ $reason }}</p>
                                    @endif
                                </td>
                            </tr>
                        </table>

                        @if($ctaUrl)
                            <table role="presentation" class="rounded" cellpadding="0" cellspacing="0" border="0" align="center" style="margin-top:26px; border-collapse:separate;">
                                <tr>
                                    <td align="center" style="background-color:#3F0687; border-radius:999px;">
                                        <a href="{{ $ctaUrl }}" target="_blank"
                                           style="display:inline-block; padding:14px 34px; font-size:16px; line-height:20px; font-weight:700; color:#FFFFFF; text-decoration:none; font-family:'Be Vietnam Pro','Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
                                            {{ $c['cta'] }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        @endif

                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 18px;">
                            <tr>
                                <td height="1" style="height:1px; background-color:#E4DCF7; font-size:0; line-height:0;">&nbsp;</td>
                            </tr>
                        </table>

                        <p style="margin:0; text-align:center; font-size:12px; line-height:18px; color:#8C88A0;">
                            @if($isEnglish)
                                If you did not register a teacher account with {{ $email }}, please ignore this email.
                            @else
                                Nếu bạn không đăng ký tài khoản giáo viên bằng {{ $email }}, vui lòng bỏ qua email này.
                            @endif
                        </p>
                    </td>
                </tr>
            </table>

            <p style="margin:18px 0 0; text-align:center; font-size:12px; line-height:18px; color:#9A95B0; font-family:'Be Vietnam Pro','Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
                &copy; {{ date('Y') }} {{ $siteName }}
            </p>
        </td>
    </tr>
</table>
</body>
</html>
