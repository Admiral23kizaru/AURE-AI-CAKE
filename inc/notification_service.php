<?php
declare(strict_types=1);
require_once __DIR__.'/env.php';
require_once __DIR__.'/phone.php';
function queue_sms(PDO $pdo,string $eventKey,string $recipient,string $template,array $data,?int $actorUserId=null,?string $reason=null): void {
    $phone=normalize_ph_phone($recipient); if(!$phone) throw new InvalidArgumentException('Invalid Philippine mobile number.');
    $stmt=$pdo->prepare("INSERT IGNORE INTO notification_outbox(event_key,recipient,actor_user_id,template_name,reason,template_data,final_state) VALUES(?,?,?,?,?,?,?)");
    $stmt->execute([$eventKey,$phone,$actorUserId,$template,$reason,json_encode($data,JSON_UNESCAPED_UNICODE),env_bool('SMS_ENABLED')?'pending':'disabled']);
}
function semaphore_otp(string $recipient,string $code): array {
    if(!env_bool('SMS_ENABLED')) return ['ok'=>false,'disabled'=>true];
    $key=(string)env_value('SEMAPHORE_API_KEY',''); if($key==='') return ['ok'=>false,'error'=>'not_configured'];
    $providerNumber=semaphore_phone_number($recipient); if($providerNumber===null)return ['ok'=>false,'error'=>'invalid_recipient'];
    $fields=['apikey'=>$key,'number'=>$providerNumber,'message'=>'Aure Cakes OTP: {otp}. Expires in 5 min.','code'=>$code];
    $sender=trim((string)env_value('SEMAPHORE_SENDER_NAME','')); if($sender!=='')$fields['sendername']=$sender;
    $ch=curl_init('https://api.semaphore.co/api/v4/otp');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($fields),CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true]);
    $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$transportError=curl_error($ch);curl_close($ch);
    $decoded=json_decode((string)$raw,true);$row=is_array($decoded)&&isset($decoded[0])&&is_array($decoded[0])?$decoded[0]:(is_array($decoded)?$decoded:[]);
    $messageId=(string)($row['message_id']??'');$status=(string)($row['status']??'');
    $rejected=in_array(strtolower($status),['failed','rejected','refunded','error'],true);
    $ok=$http>=200&&$http<300&&$messageId!==''&&!$rejected;
    $errorCode=$transportError!==''?'transport_error':($http<200||$http>=300?'http_'.$http:($messageId===''?'provider_rejected':($rejected?'provider_'.$status:null)));
    if(!$ok)error_log('Semaphore OTP failed: '.($errorCode??'unknown_error').'; sender='.(string)($sender?:'default'));
    return ['ok'=>$ok,'id'=>$messageId,'status'=>$status,'error'=>$errorCode];
}
function render_sms_template(string $name,array $d): string {
    $order=mb_substr(trim((string)($d['order_number']??'')),0,24);
    $customer=preg_split('/\s+/u',trim((string)($d['customer_name']??'')))[0]??'';
    $customer=mb_substr($customer,0,18);
    $pickup='';
    $date=trim((string)($d['pickup_date']??''));$time=trim((string)($d['pickup_time']??''));
    if($date!==''&&$time!==''){try{$pickup=(new DateTimeImmutable($date.' '.$time))->format('M j, g:i A');}catch(Throwable $ignored){$pickup=trim($date.' '.$time);}}
    $total=number_format((float)($d['total']??0),2,'.','');
    $payment=strtolower((string)($d['payment_method']??'cash'));
    $type=strtolower((string)($d['order_type']??'normal'));
    if($name==='order_placed'){
        if($type==='ai')$message="Aure Cakes: Hi {$customer}, AI request {$order} submitted for pricing. Pickup {$pickup}.";
        elseif($payment==='gcash')$message="Aure Cakes: Hi {$customer}, {$order} placed via GCash. Complete payment. Pickup {$pickup}. Total PHP {$total}.";
        else $message="Aure Cakes: Hi {$customer}, {$order} placed. Pay cash at pickup {$pickup}. Total PHP {$total}.";
    }else{
        $map=['payment_received'=>"Aure Cakes: {$order} GCash payment received.",'order_confirmed'=>"Aure Cakes: {$order} confirmed.",'order_preparing'=>"Aure Cakes: {$order} is being prepared.",'order_ready'=>"Aure Cakes: {$order} ready for pickup.",'order_completed'=>"Aure Cakes: {$order} completed. Thank you.",'order_cancelled'=>"Aure Cakes: {$order} cancelled.",'pickup_reminder'=>"Aure Cakes: {$order} pickup is tomorrow.",'custom_message'=>(string)($d['message']??'')];
        $message=$map[$name]??'Aure Cakes order update.';
    }
    $message=trim((string)preg_replace('/\s+/u',' ',$message));
    return mb_substr($message,0,160);
}

/** Deliver one queued event immediately when a web request created it. */
function dispatch_sms_event(PDO $pdo,string $eventKey): bool {
    if(!env_bool('SMS_ENABLED'))return false;
    $q=$pdo->prepare("SELECT * FROM notification_outbox WHERE event_key=? AND final_state='pending' AND next_attempt_at<=NOW() AND attempts<5 LIMIT 1");
    $q->execute([$eventKey]);$row=$q->fetch();if(!$row)return false;
    $apiKey=trim((string)env_value('SEMAPHORE_API_KEY',''));
    $number=semaphore_phone_number((string)$row['recipient']);
    if($apiKey===''||$number===null||!function_exists('curl_init')||!function_exists('curl_exec')){
        $pdo->prepare('UPDATE notification_outbox SET last_error=? WHERE id=?')->execute(['SMS provider configuration unavailable',$row['id']]);
        return false;
    }
    $data=json_decode((string)$row['template_data'],true)?:[];
    $fields=['apikey'=>$apiKey,'number'=>$number,'message'=>render_sms_template((string)$row['template_name'],$data)];
    $sender=trim((string)env_value('SEMAPHORE_SENDER_NAME',''));if($sender!=='')$fields['sendername']=$sender;
    $curl=curl_init('https://api.semaphore.co/api/v4/messages');
    curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($fields),CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true]);
    $raw=curl_exec($curl);$http=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$transportError=curl_error($curl);curl_close($curl);
    $decoded=json_decode((string)$raw,true);$provider=is_array($decoded)&&isset($decoded[0])&&is_array($decoded[0])?$decoded[0]:(is_array($decoded)?$decoded:[]);
    $messageId=trim((string)($provider['message_id']??''));$status=trim((string)($provider['status']??''));
    $rejected=in_array(strtolower($status),['failed','rejected','refunded','error'],true);
    $ok=$http>=200&&$http<300&&$messageId!==''&&!$rejected;$attempt=(int)$row['attempts']+1;
    if($ok){$pdo->prepare("UPDATE notification_outbox SET attempts=?,provider_message_id=?,provider_status=?,final_state='sent',sent_at=NOW(),last_error=NULL WHERE id=?")->execute([$attempt,$messageId,$status?:'sent',$row['id']]);return true;}
    $final=$attempt>=5?'failed':'pending';$delay=min(60,(2**$attempt)*5);$error=$transportError!==''?'transport_error':($http<200||$http>=300?'http_'.$http:($messageId===''?'provider_rejected':'provider_'.$status));
    $pdo->prepare('UPDATE notification_outbox SET attempts=?,provider_status=?,final_state=?,next_attempt_at=DATE_ADD(NOW(),INTERVAL ? MINUTE),last_error=? WHERE id=?')->execute([$attempt,$status?:null,$final,$delay,mb_substr($error,0,255),$row['id']]);
    return false;
}
function dispatch_sms_event_safely(PDO $pdo,string $eventKey): bool {try{return dispatch_sms_event($pdo,$eventKey);}catch(Throwable $error){error_log('SMS dispatch failed for '.$eventKey.': '.$error->getMessage());return false;}}

function queue_custom_sms(PDO $pdo,int $orderHeaderId,int $actorUserId,string $recipient,string $message,string $reason): string {
    $message=trim(preg_replace('/\s+/u',' ',$message)??''); $reason=trim($reason);
    if($message==='' || mb_strlen($message)>160) throw new InvalidArgumentException('Message must contain 1 to 160 characters.');
    if(mb_strlen($reason)<3 || mb_strlen($reason)>255) throw new InvalidArgumentException('A short audit reason is required.');
    $event='custom-order-'.$orderHeaderId.'-'.bin2hex(random_bytes(8));
    queue_sms($pdo,$event,$recipient,'custom_message',['message'=>$message],$actorUserId,$reason);
    return $event;
}
