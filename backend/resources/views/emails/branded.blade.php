<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $title }}</title>
{{-- Email clients that support web fonts get the MetalIndex fonts; others fall back. --}}
<link href="https://fonts.googleapis.com/css2?family=Caveat:wght@700&family=Fredoka:wght@600;700&family=Lexend:wght@400;600&display=swap" rel="stylesheet">
<style>
  body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; }
  a { color: #3b7023; }
  @media only screen and (max-width: 620px) {
    .mi-container { width: 100% !important; }
    .mi-pad { padding-left: 24px !important; padding-right: 24px !important; }
    .mi-title { font-size: 28px !important; }
    .mi-feature { display: block !important; width: 100% !important; padding: 0 0 12px 0 !important; }
    .mi-tiles { display: none !important; }
  }
</style>
</head>
<body style="margin:0; padding:0; background-color:#e9ece6;">
{{-- Preview text shown by inbox lists, hidden in the message itself. --}}
<div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#e9ece6; opacity:0;">{{ $preheader }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#e9ece6;">
<tr>
<td align="center" style="padding:32px 12px;">

  <table role="presentation" class="mi-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px; background-color:#fefdf3; border:1px solid #e6e2cc; border-radius:18px; border-collapse:separate; overflow:hidden;">

    {{-- Header: wordmark + element tiles --}}
    <tr>
      <td class="mi-pad" style="padding:30px 44px 0 44px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
          <tr>
            <td style="font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:700; font-size:22px; color:#013847;">
              <a href="{{ $frontendUrl }}" style="color:#013847; text-decoration:none;">Metal<span style="color:#4a862c;">Index</span></a>
            </td>
            <td align="right" class="mi-tiles">
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" aria-hidden="true">
                <tr>
                  <td width="34" height="34" align="center" style="width:34px; height:34px; background-color:#013847; border-radius:7px; font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:600; font-size:14px; color:#fefdf3;">Pb</td>
                  <td width="6" style="width:6px;"></td>
                  <td width="34" height="34" align="center" style="width:34px; height:34px; background-color:#4a862c; border-radius:7px; font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:600; font-size:14px; color:#fefdf3;">Cd</td>
                  <td width="6" style="width:6px;"></td>
                  <td width="34" height="34" align="center" style="width:34px; height:34px; background-color:#eef6e6; border:1px solid #cfe3c0; border-radius:7px; font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:600; font-size:14px; color:#013847;">As</td>
                  <td width="6" style="width:6px;"></td>
                  <td width="34" height="34" align="center" style="width:34px; height:34px; background-color:#0b7a86; border-radius:7px; font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:600; font-size:14px; color:#fefdf3;">Hg</td>
                </tr>
              </table>
            </td>
          </tr>
        </table>
      </td>
    </tr>

    {{-- Body --}}
    <tr>
      <td class="mi-pad" style="padding:30px 44px 34px 44px; font-family:Lexend, 'Segoe UI', Arial, sans-serif;">
        <p style="margin:0 0 10px 0; font-family:Caveat, 'Segoe Script', 'Brush Script MT', Georgia, serif; font-weight:700; font-size:26px; line-height:1.1; color:#4a862c;">{{ $greeting }}</p>
        <h1 class="mi-title" style="margin:0 0 16px 0; font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:700; font-size:32px; line-height:1.18; color:#0f3445;">{{ $title }}</h1>
        <p style="margin:0 0 22px 0; font-size:15px; line-height:1.65; color:#46596a;">{{ $intro }}</p>

        @if ($button)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px 0;">
          <tr>
            <td align="center" bgcolor="#013847" style="background-color:#013847; border-radius:12px;">
              <a href="{{ $button['url'] }}" target="_blank" style="display:inline-block; padding:15px 30px; font-family:Lexend, 'Segoe UI', Arial, sans-serif; font-weight:600; font-size:15px; line-height:1; color:#fefdf3; text-decoration:none; border-radius:12px;">{{ $button['label'] }}&nbsp;&nbsp;&rarr;</a>
            </td>
          </tr>
        </table>
        @endif

        @if (! empty($features))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eef6e6; border-radius:14px; margin:0 0 20px 0;">
          <tr>
            <td style="padding:18px 20px;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  @foreach ($features as $i => $feature)
                  <td class="mi-feature" valign="top" width="{{ (int) floor(100 / count($features)) }}%" style="padding:0 10px 0 0;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                      <tr>
                        <td width="26" height="26" align="center" valign="middle" style="width:26px; height:26px; background-color:#4a862c; border-radius:13px; font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:600; font-size:13px; color:#fefdf3;">{{ $i + 1 }}</td>
                      </tr>
                      <tr>
                        <td style="padding-top:8px; font-size:12.5px; font-weight:600; line-height:1.4; color:#0f3445;">{{ $feature }}</td>
                      </tr>
                    </table>
                  </td>
                  @endforeach
                </tr>
              </table>
            </td>
          </tr>
        </table>
        @endif

        @if ($notice)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eef6e6; border-radius:14px; margin:0 0 20px 0;">
          <tr>
            <td style="padding:16px 20px; font-size:13.5px; line-height:1.6; color:#34492a;">{{ $notice }}</td>
          </tr>
        </table>
        @endif

        <p style="margin:0; font-size:12.5px; line-height:1.6; color:#5b6b78;">{{ $footnote }}</p>

        @if ($button)
        <p style="margin:16px 0 0 0; padding-top:14px; border-top:1px solid #e6e2cc; font-size:11.5px; line-height:1.6; color:#5b6b78;">Button not working? Copy this link into your browser:<br><a href="{{ $button['url'] }}" style="color:#3b7023; word-break:break-all;">{{ $button['url'] }}</a></p>
        @endif
      </td>
    </tr>

    {{-- Footer --}}
    <tr>
      <td class="mi-pad" bgcolor="#013847" style="background-color:#013847; padding:18px 44px; font-family:Lexend, 'Segoe UI', Arial, sans-serif;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
          <tr>
            <td style="font-size:12px; color:#cfe3d6;">Cleaner environment, brighter future.</td>
            <td align="right" style="font-family:Fredoka, 'Trebuchet MS', Arial, sans-serif; font-weight:600; font-size:13px; color:#fefdf3;">{{ $appName }}</td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  <p style="margin:16px 0 0 0; font-family:Lexend, 'Segoe UI', Arial, sans-serif; font-size:11px; line-height:1.6; color:#5b6b78;">{{ $appName }} · Environmental Intelligence Platform · This is an automated message.</p>

</td>
</tr>
</table>
</body>
</html>
