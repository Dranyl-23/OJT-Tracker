@php
    $logoFile = resource_path('mail/brand-mark.png');
    $logoSrc = isset($message) && is_file($logoFile)
        ? $message->embed($logoFile)
        : null;
    $appName = config('app.name', 'OJT Duty Hours Tracker');
    $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url')), '/');
    $appHost = parse_url($frontendUrl, PHP_URL_HOST) ?: 'OJT Duty Hours';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="light" />
    <meta name="supported-color-schemes" content="light" />
    <title>{{ $subject }}</title>
    <style>
        @media only screen and (max-width: 600px) {
            .email-shell {
                padding: 20px 12px !important;
            }
            .email-card {
                padding: 28px 22px !important;
                border-radius: 20px !important;
            }
            .email-heading {
                font-size: 24px !important;
            }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f4f1ea;color:#161513;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased;">
    {{-- Hidden preheader for inbox preview --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:#f4f1ea;">
        {{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f1ea" style="background-color:#f4f1ea;width:100%;">
        <tr>
            <td align="center" class="email-shell" style="padding:36px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;width:100%;">
                    {{-- Header brand lockup --}}
                    <tr>
                        <td style="padding:0 4px 20px 4px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td valign="middle" style="text-align:left;">
                                        <a href="{{ $frontendUrl }}" style="text-decoration:none;color:#161513;">
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td valign="middle" style="padding-right:12px;">
                                                        @if ($logoSrc)
                                                            <img
                                                                src="{{ $logoSrc }}"
                                                                width="38"
                                                                height="38"
                                                                alt="OJT Duty Hours"
                                                                style="display:block;width:38px;height:38px;border:0;border-radius:10px;"
                                                            />
                                                        @else
                                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                                <tr>
                                                                    <td
                                                                        align="center"
                                                                        valign="middle"
                                                                        bgcolor="#161513"
                                                                        style="width:38px;height:38px;border-radius:10px;background-color:#161513;color:#f4f1ea;font-size:13px;font-weight:700;letter-spacing:-0.02em;"
                                                                    >
                                                                        OJT
                                                                    </td>
                                                                </tr>
                                                            </table>
                                                        @endif
                                                    </td>
                                                    <td valign="middle">
                                                        <div style="font-size:15px;line-height:1.25;font-weight:600;letter-spacing:-0.02em;color:#161513;">
                                                            OJT Duty Hours
                                                        </div>
                                                        <div style="font-size:12px;line-height:1.35;color:#6e6961;margin-top:2px;">
                                                            Internship attendance log
                                                        </div>
                                                    </td>
                                                </tr>
                                            </table>
                                        </a>
                                    </td>
                                    <td valign="middle" align="right" style="text-align:right;font-size:12px;color:#6e6961;">
                                        <a href="{{ $frontendUrl }}" style="color:#6e6961;text-decoration:none;">
                                            {{ $appHost }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Main card --}}
                    <tr>
                        <td
                            class="email-card"
                            bgcolor="#ffffff"
                            style="background-color:#ffffff;border:1px solid #e2ddd3;border-radius:24px;padding:36px 34px;"
                        >
                            {{-- Eyebrow badge --}}
                            <div style="margin-bottom:16px;">
                                <span style="display:inline-block;background-color:#f6e7dd;color:#b34e1f;border-radius:9999px;padding:5px 12px;font-size:11px;font-weight:600;letter-spacing:0.1em;text-transform:uppercase;">
                                    {{ $eyebrow }}
                                </span>
                            </div>

                            {{-- Display headline --}}
                            <h1
                                class="email-heading"
                                style="margin:0 0 14px 0;font-size:28px;line-height:1.14;font-weight:600;letter-spacing:-0.035em;color:#161513;"
                            >
                                {{ $headline }}
                            </h1>

                            {{-- Greeting & intro --}}
                            <p style="margin:0 0 14px 0;font-size:15px;line-height:1.65;color:#161513;">
                                Hi {{ $recipientName }},
                            </p>
                            @foreach ($bodyLines as $line)
                                <p style="margin:0 0 16px 0;font-size:15px;line-height:1.65;color:#555049;">
                                    {{ $line }}
                                </p>
                            @endforeach

                            {{-- Primary pill CTA --}}
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 26px 0;">
                                <tr>
                                    <td
                                        align="center"
                                        bgcolor="#161513"
                                        style="border-radius:9999px;background-color:#161513;"
                                    >
                                        <a
                                            href="{{ $actionUrl }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            style="display:inline-block;padding:13px 26px;font-size:14px;line-height:1.2;font-weight:600;color:#f4f1ea;text-decoration:none;border-radius:9999px;"
                                        >
                                            {{ $actionText }} &rarr;
                                        </a>
                                    </td>
                                    @if (! empty($secondaryActionText) && ! empty($secondaryActionUrl))
                                        <td style="width:10px;"></td>
                                        <td
                                            align="center"
                                            bgcolor="#f7f4ee"
                                            style="border-radius:9999px;background-color:#f7f4ee;border:1px solid #d5cec2;"
                                        >
                                            <a
                                                href="{{ $secondaryActionUrl }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                style="display:inline-block;padding:12px 22px;font-size:14px;line-height:1.2;font-weight:600;color:#161513;text-decoration:none;border-radius:9999px;"
                                            >
                                                {{ $secondaryActionText }}
                                            </a>
                                        </td>
                                    @endif
                                </tr>
                            </table>

                            {{-- Expiry / security callout --}}
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px 0;">
                                <tr>
                                    <td
                                        bgcolor="#f7f4ee"
                                        style="background-color:#f7f4ee;border:1px solid #e5dfd4;border-radius:14px;padding:14px 16px;font-size:13px;line-height:1.55;color:#555049;"
                                    >
                                        <strong style="color:#161513;">Good to know:</strong>
                                        {{ $callout }}
                                    </td>
                                </tr>
                            </table>

                            {{-- Hairline divider + fallback copy URL --}}
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="border-top:1px solid #ece7dd;padding-top:20px;font-size:12px;line-height:1.6;color:#6e6961;">
                                        If the button above doesn&apos;t work, copy and paste this link into your browser:
                                        <div style="margin-top:6px;word-break:break-all;">
                                            <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="color:#b34e1f;text-decoration:underline;">
                                                {{ $actionUrl }}
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="padding:20px 8px 0 8px;text-align:center;font-size:12px;line-height:1.6;color:#6e6961;">
                            <div style="font-weight:500;color:#161513;">
                                {{ $appName }} &middot; Private, traceable internship records
                            </div>
                            <div style="margin-top:4px;color:#9b958b;">
                                Timestamps stored in UTC &middot; &copy; {{ date('Y') }} {{ $appHost }}
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
