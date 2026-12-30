<?php

namespace Tirian\Plugins\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use SensitiveParameter;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugin;

// sends mail over smtp
class Mail extends Plugin
{
    function Register()
    {
        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException("Mail plugin needs phpmailer, run: composer require phpmailer/phpmailer");
        }

        $this->Key("MAIL_HOST", "string", required: true);
        $this->Key("MAIL_PORT", "int", default: 465);
        $this->Key("MAIL_USER", "string", required: true);
        $this->Key("MAIL_PASS", "string", required: true);
        // the address it's sent from, MAIL_USER when empty
        $this->Key("MAIL_FROM", "string", default: "");
        $this->Key("MAIL_FROM_NAME", "string", default: "");
    }

    // $html can be null for a plain text mail. $replyTo is an address, or [address, name]
    // $account sends it from another mailbox on the same server, ["user" => address, "pass" => password, "name" => name]
    // throws when it couldn't be sent. in dev without the keys set it only goes to the log
    static function Send($to, $subject, $html, $text, $replyTo = null, #[SensitiveParameter] $account = null)
    {
        self::Instance();
        $keys = ["MAIL_HOST", "MAIL_USER", "MAIL_PASS"];
        if ($account !== null) {
            $keys = ["MAIL_HOST"];
        }
        if (FrameworkConfig::Skip("mail", $keys)) {
            error_log("Tirian mail to " . $to . ": " . $subject . "\n" . $text);
            return;
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = FrameworkConfig::Get("MAIL_HOST");
        $mail->Port = FrameworkConfig::Get("MAIL_PORT");
        $mail->SMTPAuth = true;
        if ($account !== null) {
            $mail->Username = $account["user"];
            $mail->Password = $account["pass"];
            $mail->setFrom($account["user"], $account["name"] ?? "");
        } else {
            $mail->Username = FrameworkConfig::Get("MAIL_USER");
            $mail->Password = FrameworkConfig::Get("MAIL_PASS");
            $from = FrameworkConfig::Get("MAIL_FROM");
            if ($from == "") {
                $from = FrameworkConfig::Get("MAIL_USER");
            }
            $mail->setFrom($from, FrameworkConfig::Get("MAIL_FROM_NAME"));
        }
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        // 465 is tls from the start, everything else starts plain and upgrades
        if ($mail->Port != 465) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        // a space hides the phpmailer version
        $mail->XMailer = " ";

        $mail->addAddress($to);
        if (is_array($replyTo)) {
            $mail->addReplyTo($replyTo[0], $replyTo[1]);
        } elseif ($replyTo !== null) {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $subject;
        if ($html === null) {
            $mail->isHTML(false);
            $mail->Body = $text;
        } else {
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
        }
        $mail->send();
    }
}
