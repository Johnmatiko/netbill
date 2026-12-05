<?php
/** SMS/email hooks. Replace the bodies with Africa's Talking / PHPMailer when ready. Failures never block billing. */
class Notifications {
    public static function sendSMS($phone, $message) {
        app_log('sms', "to=$phone msg=$message");
        return true;
    }
}
