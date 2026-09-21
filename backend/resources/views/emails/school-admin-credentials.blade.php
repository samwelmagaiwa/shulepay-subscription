<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ShulePay Account Created</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 0; }
    .wrapper { max-width: 560px; margin: 40px auto; background: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,.08); }
    .header { background: #1a3a6b; padding: 28px 32px; text-align: center; }
    .header h1 { color: #ffffff; margin: 0; font-size: 22px; letter-spacing: .5px; }
    .header p  { color: #a8c4f0; margin: 6px 0 0; font-size: 13px; }
    .body { padding: 32px; color: #333333; line-height: 1.6; }
    .body p { margin: 0 0 14px; }
    .credentials { background: #f0f4ff; border: 1px solid #c7d4f0; border-radius: 6px; padding: 18px 22px; margin: 20px 0; }
    .credentials table { width: 100%; border-collapse: collapse; }
    .credentials td { padding: 6px 0; font-size: 14px; }
    .credentials td:first-child { color: #555; width: 140px; }
    .credentials td:last-child { font-weight: 700; color: #1a3a6b; word-break: break-all; }
    .btn { display: inline-block; margin-top: 8px; padding: 12px 28px; background: #1a3a6b; color: #fff; text-decoration: none; border-radius: 6px; font-size: 14px; font-weight: 600; }
    .warning { background: #fff8e1; border-left: 4px solid #f5a623; padding: 12px 16px; border-radius: 4px; font-size: 13px; color: #7a5c00; margin-top: 20px; }
    .footer { background: #f4f6f9; padding: 18px 32px; text-align: center; font-size: 12px; color: #999; }
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="header">
      <h1>ShulePay</h1>
      <p>School Management System</p>
    </div>
    <div class="body">
      <p>Hello,</p>
      <p>Your administrator account for <strong>{{ $schoolName }}</strong> has been created. Please use the credentials below to log in for the first time:</p>

      <div class="credentials">
        <table>
          <tr>
            <td>Email:</td>
            <td>{{ $adminEmail }}</td>
          </tr>
          <tr>
            <td>Password:</td>
            <td>{{ $tempPassword }}</td>
          </tr>
        </table>
      </div>

      <a href="{{ $loginUrl }}" class="btn">Log in to ShulePay →</a>

      <div class="warning">
        <strong>Important:</strong> You must change your password immediately after logging in. This is a temporary password and must be changed before you can use the system.
      </div>

      <p style="margin-top:20px;">If you have any questions, please contact the ShulePay support team.</p>
      <p>Thank you,<br><strong>The ShulePay Team</strong></p>
    </div>
    <div class="footer">
      This email was sent automatically. Please do not reply.
    </div>
  </div>
</body>
</html>
