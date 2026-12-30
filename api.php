<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    ]);
    session_start();
}
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connect.php';
function out($data, $code=200) { http_response_code($code); echo json_encode($data); exit; }
function input() { return json_decode(file_get_contents('php://input'), true) ?? $_POST; }
function requireUser() { if (empty($_SESSION['user'])) out(['success'=>false,'message'=>'Please log in first.'],401); return $_SESSION['user']; }

$action = $_GET['action'] ?? '';
$data = input();

function otpConfig() {
    $file = __DIR__ . '/config.local.php';
    if (!is_file($file)) return [];
    $cfg = require $file;
    return is_array($cfg) ? $cfg : [];
}
function sendOtpEmail($to, $otp, $cfg) {
    $mail = $cfg['email'] ?? [];
    if (empty($mail['host']) || empty($mail['username']) || empty($mail['password']) || empty($mail['from_email'])) {
        throw new Exception('Email delivery is not configured. Complete the SMTP settings in config.local.php.');
    }
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) throw new Exception('PHPMailer is missing. Run: composer require phpmailer/phpmailer');
    require_once $autoload;
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host = $mail['host'];
    $m->SMTPAuth = true;
    $m->Username = $mail['username'];
    $m->Password = $mail['password'];
    $m->SMTPSecure = $mail['encryption'] ?? 'tls';
    $m->Port = (int)($mail['port'] ?? 587);
    $m->CharSet = 'UTF-8';
    $m->setFrom($mail['from_email'], $mail['from_name'] ?? 'NexGen');
    $m->addAddress($to);
    $m->isHTML(true);
    $m->Subject = 'NexGen password reset OTP';
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $m->Body = '<p>Your NexGen password reset code is:</p><h2 style="letter-spacing:5px">'.$safeOtp.'</h2><p>This code expires in 5 minutes. Do not share it with anyone.</p>';
    $m->AltBody = "Your NexGen password reset code is $otp. It expires in 5 minutes. Do not share it.";
    $m->send();
}
function normalizeSmsNumber($number) {
    $number = trim($number);
    if (preg_match('/^\\+[1-9][0-9]{7,14}$/', $number)) return $number;
    $digits = preg_replace('/[^0-9]/', '', $number);
    // Malaysian local mobile numbers such as 0123456789 become +60123456789.
    if (preg_match('/^0[1-9][0-9]{7,9}$/', $digits)) return '+60' . substr($digits, 1);
    return '';
}
function sendOtpSms($to, $otp, $cfg) {
    $sms = $cfg['sms'] ?? [];
    foreach (['account_sid','auth_token','from_number'] as $key) {
        if (empty($sms[$key])) throw new Exception('SMS delivery is not configured. Complete the Twilio settings in config.local.php.');
    }
    if (!function_exists('curl_init')) throw new Exception('PHP cURL extension is required for SMS delivery.');
    $to = normalizeSmsNumber($to);
    if ($to === '') throw new Exception('Enter a valid phone number. Use a Malaysian mobile number such as 0123456789 or international format +60123456789.');
    $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sms['account_sid']) . '/Messages.json';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['To'=>$to, 'From'=>$sms['from_number'], 'Body'=>"Your NexGen password reset OTP is $otp. It expires in 5 minutes. Do not share it."]),
        CURLOPT_USERPWD => $sms['account_sid'] . ':' . $sms['auth_token'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20
    ]);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300) {
        error_log('NexGen SMS error: HTTP '.$status.' '.$error.' '.$response);
        throw new Exception('SMS could not be sent. Check Twilio credentials, sender number, account balance and destination permissions.');
    }
}
if ($action === 'request_password_otp') {
    $identity = trim($data['identity'] ?? '');
    $channel = $data['channel'] ?? '';
    if ($identity === '' || !in_array($channel, ['email','sms'], true)) out(['success'=>false,'message'=>'Enter your registered email/phone and choose Email or SMS.'],422);
    if ($channel === 'email' && !filter_var($identity, FILTER_VALIDATE_EMAIL)) out(['success'=>false,'message'=>'Enter a valid registered email address to receive Email OTP.'],422);
    if ($channel === 'sms' && normalizeSmsNumber($identity) === '') out(['success'=>false,'message'=>'Enter a valid registered phone number, e.g. 0123456789 or +60123456789.'],422);
    $s=$conn->prepare('SELECT user_id,email_phone FROM users WHERE email_phone=? LIMIT 1');
    $s->bind_param('s',$identity); $s->execute(); $account=$s->get_result()->fetch_assoc();
    if (!$account) out(['success'=>false,'message'=>'No account matches that email/phone. Please check the details or register first.'],404);
    $s=$conn->prepare('SELECT created_at FROM password_reset_otps WHERE user_id=? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) ORDER BY otp_id DESC LIMIT 1');
    $s->bind_param('i',$account['user_id']); $s->execute();
    if ($s->get_result()->fetch_assoc()) out(['success'=>false,'message'=>'Please wait 60 seconds before requesting another OTP.'],429);
    $cfg=otpConfig(); $otp=(string)random_int(100000,999999); $hash=password_hash($otp,PASSWORD_DEFAULT);
    try {
        if ($channel==='email') sendOtpEmail($identity,$otp,$cfg); else sendOtpSms($identity,$otp,$cfg);
    } catch (Throwable $e) {
        error_log('NexGen OTP delivery error: '.$e->getMessage());
        out(['success'=>false,'message'=>$e->getMessage()],503);
    }
    $s=$conn->prepare('INSERT INTO password_reset_otps(user_id,channel,otp_hash,expires_at,attempts,used_at,created_at) VALUES(?,?,?,DATE_ADD(NOW(), INTERVAL 5 MINUTE),0,NULL,NOW())');
    $s->bind_param('iss',$account['user_id'],$channel,$hash);
    if(!$s->execute()) out(['success'=>false,'message'=>'Could not create OTP. Please try again.'],500);
    out(['success'=>true,'message'=>'OTP sent successfully. Check your '.($channel==='email'?'email inbox/spam folder':'SMS messages').'. It expires in 5 minutes.']);
}
if ($action === 'reset_password') {
    $identity=trim($data['identity']??''); $channel=$data['channel']??''; $otp=trim($data['otp']??'');
    $pass=$data['password']??''; $confirm=$data['confirm']??'';
    if($identity==='' || !in_array($channel,['email','sms'],true) || !preg_match('/^[0-9]{6}$/',$otp)) out(['success'=>false,'message'=>'Enter your account details and the 6-digit OTP.'],422);
    if(strlen($pass)<8) out(['success'=>false,'message'=>'Password must be at least 8 characters.'],422);
    if($pass!==$confirm) out(['success'=>false,'message'=>'New passwords do not match.'],422);
    $s=$conn->prepare('SELECT user_id FROM users WHERE email_phone=? LIMIT 1'); $s->bind_param('s',$identity); $s->execute(); $account=$s->get_result()->fetch_assoc();
    if(!$account) out(['success'=>false,'message'=>'Account not found.'],404);
    $s=$conn->prepare('SELECT otp_id,otp_hash,attempts FROM password_reset_otps WHERE user_id=? AND channel=? AND used_at IS NULL AND expires_at>NOW() ORDER BY otp_id DESC LIMIT 1');
    $s->bind_param('is',$account['user_id'],$channel); $s->execute(); $record=$s->get_result()->fetch_assoc();
    if(!$record) out(['success'=>false,'message'=>'OTP expired or not found. Request a new OTP.'],422);
    if((int)$record['attempts']>=5) out(['success'=>false,'message'=>'Too many incorrect attempts. Request a new OTP.'],429);
    if(!password_verify($otp,$record['otp_hash'])) {
        $s=$conn->prepare('UPDATE password_reset_otps SET attempts=attempts+1 WHERE otp_id=?'); $s->bind_param('i',$record['otp_id']); $s->execute();
        out(['success'=>false,'message'=>'Incorrect OTP. Please try again.'],422);
    }
    $newHash=password_hash($pass,PASSWORD_DEFAULT);
    $conn->begin_transaction();
    try {
        $s=$conn->prepare('UPDATE users SET password_hash=? WHERE user_id=?'); $s->bind_param('si',$newHash,$account['user_id']); $s->execute();
        $s=$conn->prepare('UPDATE password_reset_otps SET used_at=NOW() WHERE otp_id=?'); $s->bind_param('i',$record['otp_id']); $s->execute();
        $s=$conn->prepare('UPDATE password_reset_otps SET used_at=NOW() WHERE user_id=? AND used_at IS NULL'); $s->bind_param('i',$account['user_id']); $s->execute();
        $conn->commit();
        out(['success'=>true,'message'=>'Password updated successfully. You can now log in with your new password.']);
    } catch(Throwable $e) { $conn->rollback(); error_log('NexGen password reset error: '.$e->getMessage()); out(['success'=>false,'message'=>'Could not update password. Please try again.'],500); }
}

if ($action === 'register') {
    $name=trim($data['name']??''); $login=trim($data['login']??''); $pass=$data['password']??''; $confirm=$data['confirm']??''; $requested=$data['role']??'customer'; $code=strtoupper(trim($data['staff_code']??''));
    if ($name==='' || $login==='' || strlen($pass)<6) out(['success'=>false,'message'=>'Complete all fields. Password must be at least 6 characters.'],422);
    if ($pass!==$confirm) out(['success'=>false,'message'=>'Passwords do not match.'],422);
    $role='customer';
    if ($requested==='staff') {
        if (!preg_match('/^STF[A-Z0-9]+$/',$code)) out(['success'=>false,'message'=>'Staff ID must start with STF. Admin accounts can only be assigned by an existing admin.'],422);
        $role='staff';
    }
    $avatarId = $role === 'customer' ? max(1, min(5, (int)($data['avatar_id'] ?? 1))) : 1;
    $stmt=$conn->prepare('INSERT INTO users (staff_code,full_name,email_phone,password_hash,role,avatar_id) VALUES (?,?,?,?,?,?)');
    $hash=password_hash($pass,PASSWORD_DEFAULT); $staffCode=in_array($role,['staff','admin'],true)?$code:null; $stmt->bind_param('sssssi',$staffCode,$name,$login,$hash,$role,$avatarId);
    if (!$stmt->execute()) out(['success'=>false,'message'=>'Email/phone or Staff ID is already registered.'],409);
    out(['success'=>true,'message'=>'Registration successful. You can now log in.']);
}
if ($action === 'login') {
    $login=trim($data['login']??''); $pass=$data['password']??'';
    $stmt=$conn->prepare('SELECT user_id,staff_code,full_name,email_phone,password_hash,role,avatar_id FROM users WHERE email_phone=? OR staff_code=? LIMIT 1');
    $stmt->bind_param('ss',$login,$login); $stmt->execute(); $user=$stmt->get_result()->fetch_assoc();
    if (!$user || !password_verify($pass,$user['password_hash'])) out(['success'=>false,'message'=>'Invalid login ID or password.'],401);
    unset($user['password_hash']); $_SESSION['user']=$user; out(['success'=>true,'user'=>$user]);
}
if ($action === 'logout') { session_destroy(); out(['success'=>true]); }
$user=requireUser();
if ($action === 'upload_menu_image') {
    if (!in_array($user['role'], ['staff','admin'], true)) out(['success'=>false,'message'=>'Staff access required.'],403);
    $itemId=(int)($_POST['item_id'] ?? 0);
    if ($itemId < 1 || empty($_FILES['food_image'])) out(['success'=>false,'message'=>'Choose a food image first.'],422);
    $file=$_FILES['food_image'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) out(['success'=>false,'message'=>'Image upload failed. Please try again.'],422);
    if (($file['size'] ?? 0) > 5*1024*1024) out(['success'=>false,'message'=>'Image must be 5MB or smaller.'],422);
    $imageInfo=@getimagesize($file['tmp_name']);
    if (!$imageInfo) out(['success'=>false,'message'=>'Please upload a valid JPG, PNG or WEBP image.'],422);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($extensions[$mime])) out(['success'=>false,'message'=>'Only JPG, PNG and WEBP images are allowed.'],422);
    $check=$conn->prepare('SELECT item_id,image_path FROM menu_items WHERE item_id=? LIMIT 1');
    $check->bind_param('i',$itemId);$check->execute();$existing=$check->get_result()->fetch_assoc();
    if (!$existing) out(['success'=>false,'message'=>'Food item not found.'],404);
    $uploadDir=__DIR__.'/uploads/menu';
    if (!is_dir($uploadDir) && !mkdir($uploadDir,0775,true)) out(['success'=>false,'message'=>'Could not create uploads/menu. Create the folder manually and allow Apache/PHP write access.'],500);
    if (!is_writable($uploadDir)) out(['success'=>false,'message'=>'The uploads/menu folder is not writable. Check folder permissions.'],500);
    $filename='food_'.$itemId.'_'.bin2hex(random_bytes(8)).'.'.$extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'],$uploadDir.'/'.$filename)) out(['success'=>false,'message'=>'Could not save the image. Check folder permissions.'],500);
    $relativePath='uploads/menu/'.$filename;
    $save=$conn->prepare('UPDATE menu_items SET image_path=? WHERE item_id=?');
    $save->bind_param('si',$relativePath,$itemId);
    if (!$save->execute()) { @unlink($uploadDir.'/'.$filename); error_log('NexGen image DB update failed: '.$save->error); out(['success'=>false,'message'=>'Image was uploaded but could not be linked in the database. Check that menu_items.image_path exists.'],500); }
    if (!empty($existing['image_path'])) {
        $oldPath=__DIR__.'/'.$existing['image_path'];
        $realOld=realpath($oldPath); $realUpload=realpath($uploadDir);
        if ($realOld && $realUpload && strpos($realOld, rtrim($realUpload, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) === 0 && is_file($realOld)) @unlink($realOld);
    }
    out(['success'=>true,'image_path'=>$relativePath,'message'=>'Food image uploaded successfully.']);
}
if ($action === 'me') out(['success'=>true,'user'=>$user]);
if ($action === 'menu') {
    $result=$conn->query("SELECT m.item_id AS id,m.item_name AS name,c.category_name AS category,m.price,CASE WHEN m.stock_quantity>0 THEN 1 ELSE 0 END AS available,m.stock_quantity,m.is_hidden AS hidden,m.image_path FROM menu_items m JOIN categories c ON c.category_id=m.category_id ORDER BY c.category_id,m.item_id");
    out(['success'=>true,'items'=>$result->fetch_all(MYSQLI_ASSOC)]);
}
if ($action === 'update_stock') {
    if (!in_array($user['role'],['staff','admin'],true)) out(['success'=>false,'message'=>'Staff access required.'],403);
    $id=(int)($data['id']??0); $quantity=filter_var($data['quantity']??null,FILTER_VALIDATE_INT);
    if ($id<1 || $quantity===false || $quantity<0 || $quantity>100000) out(['success'=>false,'message'=>'Enter a valid quantity from 0 to 100000.'],422);
    $stmt=$conn->prepare('UPDATE menu_items SET stock_quantity=? WHERE item_id=?');
    $stmt->bind_param('ii',$quantity,$id); $stmt->execute();
    if ($stmt->affected_rows===0) { $check=$conn->prepare('SELECT item_id FROM menu_items WHERE item_id=?'); $check->bind_param('i',$id); $check->execute(); if (!$check->get_result()->fetch_assoc()) out(['success'=>false,'message'=>'Food item not found.'],404); }
    out(['success'=>true,'quantity'=>$quantity,'available'=>$quantity>0]);
}
if ($action === 'admin_staff_list') {
    if ($user['role']!=='admin') out(['success'=>false,'message'=>'Admin access required.'],403);
    $result=$conn->query("SELECT user_id,staff_code,full_name,email_phone,role,created_at FROM users WHERE role IN ('staff','admin') ORDER BY role,full_name");
    out(['success'=>true,'staff'=>$result->fetch_all(MYSQLI_ASSOC)]);
}
if ($action === 'promote_staff') {
    if ($user['role']!=='admin') out(['success'=>false,'message'=>'Admin access required.'],403);
    $id=(int)($data['user_id']??0);
    if ($id<1 || $id===(int)$user['user_id']) out(['success'=>false,'message'=>'Select a valid staff account.'],422);
    $stmt=$conn->prepare("UPDATE users SET role='admin' WHERE user_id=? AND role='staff'");
    $stmt->bind_param('i',$id); $stmt->execute();
    if ($stmt->affected_rows!==1) out(['success'=>false,'message'=>'Staff account not found or already an admin.'],404);
    out(['success'=>true,'message'=>'Staff account has been promoted to admin.']);
}
if ($action === 'add_menu' || $action === 'toggle_menu') {
    if (!in_array($user['role'],['staff','admin'])) out(['success'=>false,'message'=>'Access denied.'],403);
    if ($action==='add_menu') { $name=trim($data['name']??''); $cat=$data['category']??''; $price=(float)($data['price']??0); $s=$conn->prepare('SELECT category_id FROM categories WHERE category_name=?'); $s->bind_param('s',$cat); $s->execute(); $c=$s->get_result()->fetch_assoc(); if (!$name||!$c||$price<=0) out(['success'=>false,'message'=>'Invalid menu details.'],422); $s=$conn->prepare('INSERT INTO menu_items(category_id,item_name,price) VALUES(?,?,?)'); $s->bind_param('isd',$c['category_id'],$name,$price); $s->execute(); out(['success'=>true]); }
    $id=(int)($data['id']??0); $field=($data['field']??'')==='available'?'is_available':'is_hidden'; $value=(int)!!($data['value']??false); $s=$conn->prepare("UPDATE menu_items SET $field=? WHERE item_id=?"); $s->bind_param('ii',$value,$id); $s->execute(); out(['success'=>true]);
}
if ($action === 'delete_menu') {
    if (!in_array($user['role'], ['staff','admin'], true)) out(['success'=>false,'message'=>'Staff access required.'],403);
    $id=(int)($data['id']??0);
    if ($id < 1) out(['success'=>false,'message'=>'Invalid food item.'],422);
    $check=$conn->prepare('SELECT image_path FROM menu_items WHERE item_id=? LIMIT 1');
    $check->bind_param('i',$id); $check->execute(); $item=$check->get_result()->fetch_assoc();
    if (!$item) out(['success'=>false,'message'=>'Food item not found.'],404);
    $delete=$conn->prepare('DELETE FROM menu_items WHERE item_id=?');
    $delete->bind_param('i',$id);
    if (!$delete->execute()) out(['success'=>false,'message'=>'Could not delete this food item.'],500);
    if (!empty($item['image_path'])) {
        $imagePath=__DIR__.'/'.$item['image_path']; $realImage=realpath($imagePath); $realUpload=realpath(__DIR__.'/uploads/menu');
        if ($realImage && $realUpload && strpos($realImage,rtrim($realUpload,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)===0 && is_file($realImage)) @unlink($realImage);
    }
    out(['success'=>true,'message'=>'Food item deleted successfully.']);
}
if ($action === 'place_order') {
    if ($user['role']!=='customer') out(['success'=>false,'message'=>'Customer account required.'],403);
    $items=$data['items']??[]; if (!$items) out(['success'=>false,'message'=>'Your cart is empty.'],422);
    $payment=$data['payment']??'Cash'; $pickup=$data['pickup']??'Standard'; if (!in_array($payment,['Cash','QR'])||!in_array($pickup,['Standard','Priority','Schedule'])) out(['success'=>false,'message'=>'Invalid order option.'],422);
    $conn->begin_transaction(); try { $number='NXG'.date('ymdHis').random_int(10,99); $note=trim($data['note']??''); $total=0; $rows=[];
      foreach($items as $it){$id=(int)($it['id']??0);$qty=(int)($it['qty']??0);if($qty<1)throw new Exception('Invalid quantity.');$s=$conn->prepare('SELECT item_name,price,stock_quantity,is_hidden FROM menu_items WHERE item_id=? FOR UPDATE');$s->bind_param('i',$id);$s->execute();$m=$s->get_result()->fetch_assoc();if(!$m||$m['is_hidden'])throw new Exception('An item is unavailable. Please refresh the menu.');if((int)$m['stock_quantity']<$qty)throw new Exception($m['item_name'].' has only '.(int)$m['stock_quantity'].' portion(s) left. Please update your cart.');$line=(float)$m['price']*$qty;$total+=$line;$rows[]=[$id,$m['item_name'],(float)$m['price'],$qty,$line];}
      $s=$conn->prepare('INSERT INTO orders(order_number,customer_id,payment_method,pickup_option,order_note,total_amount) VALUES(?,?,?,?,?,?)');$s->bind_param('sisssd',$number,$user['user_id'],$payment,$pickup,$note,$total);$s->execute();$orderId=$conn->insert_id;
      $stockUpdate=$conn->prepare('UPDATE menu_items SET stock_quantity=stock_quantity-? WHERE item_id=? AND stock_quantity>=?');
      $s=$conn->prepare('INSERT INTO order_items(order_id,item_id,item_name,unit_price,quantity,line_total) VALUES(?,?,?,?,?,?)');foreach($rows as $r){$stockUpdate->bind_param('iii',$r[3],$r[0],$r[3]);$stockUpdate->execute();if($stockUpdate->affected_rows!==1)throw new Exception($r[1].' stock changed. Please refresh and try again.');$s->bind_param('iisdid',$orderId,$r[0],$r[1],$r[2],$r[3],$r[4]);$s->execute();}$conn->commit();out(['success'=>true,'order_number'=>$number,'total'=>$total]);
    } catch(Throwable $e){$conn->rollback();out(['success'=>false,'message'=>$e->getMessage()],422);}
}
if ($action === 'orders') {
    $where=$user['role']==='customer'?'WHERE o.customer_id=?':($user['role']==='staff'?'WHERE o.order_status IN (\'Preparing\',\'Ready\')':'');
    if($user['role']==='customer'){$s=$conn->prepare("SELECT o.* FROM orders o $where ORDER BY o.ordered_at DESC");$s->bind_param('i',$user['user_id']);$s->execute();$res=$s->get_result();}else{$res=$conn->query("SELECT o.*,u.full_name FROM orders o JOIN users u ON u.user_id=o.customer_id $where ORDER BY o.ordered_at ASC");}
    $orders=[];while($o=$res->fetch_assoc()){$o['items']=[];$s=$conn->prepare('SELECT item_name AS name,quantity AS qty,unit_price,line_total FROM order_items WHERE order_id=?');$s->bind_param('i',$o['order_id']);$s->execute();$o['items']=$s->get_result()->fetch_all(MYSQLI_ASSOC);$orders[]=$o;}out(['success'=>true,'orders'=>$orders]);
}
if ($action === 'update_order') {if(!in_array($user['role'],['staff','admin']))out(['success'=>false,'message'=>'Access denied.'],403);$id=(int)($data['id']??0);$status=$data['status']??'';if(!in_array($status,['Ready','Completed']))out(['success'=>false,'message'=>'Invalid status.'],422);$s=$conn->prepare('UPDATE orders SET order_status=? WHERE order_id=?');$s->bind_param('si',$status,$id);$s->execute();out(['success'=>true]);}
if ($action === 'feedback') {
    if ($user['role'] !== 'customer') out(['success'=>false,'message'=>'Customer account required.'],403);
    $ratings = $data['ratings'] ?? [];
    if (!is_array($ratings) || count($ratings) !== 5) out(['success'=>false,'message'=>'Please rate all five questions.'],422);
    for ($question=1; $question<=5; $question++) {
        $rating = filter_var($ratings[$question] ?? null, FILTER_VALIDATE_INT);
        if ($rating === false || $rating < 1 || $rating > 5) {
            out(['success'=>false,'message'=>'Please provide a rating from 1 to 5 for every question.'],422);
        }
    }
    $comment = trim($data['comment'] ?? '');
    $conn->begin_transaction();
    try {
        $s = $conn->prepare('INSERT INTO feedback(customer_id,comment) VALUES(?,?)');
        $s->bind_param('is', $user['user_id'], $comment);
        $s->execute();
        $feedbackId = $conn->insert_id;
        $s = $conn->prepare('INSERT INTO feedback_ratings(feedback_id,question_no,rating) VALUES(?,?,?)');
        for ($question=1; $question<=5; $question++) {
            $rating = (int)$ratings[$question];
            $s->bind_param('iii', $feedbackId, $question, $rating);
            $s->execute();
        }
        $conn->commit();
        out(['success'=>true,'message'=>'Feedback submitted.']);
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('NexGen feedback save error: '.$e->getMessage());
        out(['success'=>false,'message'=>'Unable to save feedback. Please try again.'],500);
    }
}
if ($action === 'admin_report') {if($user['role']!=='admin')out(['success'=>false,'message'=>'Admin access required.'],403);$summary=$conn->query("SELECT COALESCE(SUM(CASE WHEN DATE(ordered_at)=CURDATE() AND order_status='Completed' THEN total_amount ELSE 0 END),0) sales, SUM(CASE WHEN order_status='Completed' THEN 1 ELSE 0 END) completed, SUM(CASE WHEN order_status IN ('Preparing','Ready') THEN 1 ELSE 0 END) active FROM orders")->fetch_assoc();$top=$conn->query('SELECT item_name, SUM(quantity) units, SUM(line_total) revenue FROM order_items GROUP BY item_name ORDER BY units DESC LIMIT 5')->fetch_all(MYSQLI_ASSOC);out(['success'=>true,'summary'=>$summary,'top'=>$top]);}
if ($action === 'admin_sales') {
    if ($user['role'] !== 'admin') out(['success'=>false,'message'=>'Admin access required.'],403);
    $from = trim($data['from'] ?? date('Y-m-d'));
    $to = trim($data['to'] ?? date('Y-m-d'));
    $status = trim($data['status'] ?? 'All');
    $validDate = static function($value) { $d=DateTime::createFromFormat('!Y-m-d',$value); return $d && $d->format('Y-m-d') === $value; };
    if (!$validDate($from) || !$validDate($to) || $from > $to) out(['success'=>false,'message'=>'Please select a valid date range.'],422);
    $sql = "SELECT o.order_id,o.order_number,o.order_status,o.payment_method,o.pickup_option,o.total_amount,o.ordered_at,u.full_name,u.email_phone FROM orders o JOIN users u ON u.user_id=o.customer_id WHERE o.ordered_at >= ? AND o.ordered_at < DATE_ADD(?, INTERVAL 1 DAY)";
    if ($status !== 'All' && in_array($status,['Preparing','Ready','Completed','Cancelled'],true)) $sql .= " AND o.order_status = ?";
    $sql .= " ORDER BY o.ordered_at DESC";
    $stmt=$conn->prepare($sql);
    if ($status !== 'All' && in_array($status,['Preparing','Ready','Completed','Cancelled'],true)) $stmt->bind_param('sss',$from,$to,$status); else $stmt->bind_param('ss',$from,$to);
    $stmt->execute(); $orders=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $summaryStmt=$conn->prepare("SELECT COALESCE(SUM(CASE WHEN order_status='Completed' THEN total_amount ELSE 0 END),0) AS sales, SUM(CASE WHEN order_status='Completed' THEN 1 ELSE 0 END) AS completed, SUM(CASE WHEN order_status IN ('Preparing','Ready') THEN 1 ELSE 0 END) AS active, COUNT(*) AS total FROM orders WHERE ordered_at >= ? AND ordered_at < DATE_ADD(?, INTERVAL 1 DAY)");
    $summaryStmt->bind_param('ss',$from,$to); $summaryStmt->execute(); $summary=$summaryStmt->get_result()->fetch_assoc();
    out(['success'=>true,'orders'=>$orders,'summary'=>$summary,'from'=>$from,'to'=>$to]);
}
if ($action === 'admin_order_detail') {
    if ($user['role'] !== 'admin') out(['success'=>false,'message'=>'Admin access required.'],403);
    $id=(int)($data['id']??0);
    $stmt=$conn->prepare('SELECT o.*,u.full_name,u.email_phone FROM orders o JOIN users u ON u.user_id=o.customer_id WHERE o.order_id=? LIMIT 1');
    $stmt->bind_param('i',$id); $stmt->execute(); $order=$stmt->get_result()->fetch_assoc();
    if (!$order) out(['success'=>false,'message'=>'Order not found.'],404);
    $itemsStmt=$conn->prepare('SELECT item_name,unit_price,quantity,line_total FROM order_items WHERE order_id=? ORDER BY order_item_id');
    $itemsStmt->bind_param('i',$id); $itemsStmt->execute(); $order['items']=$itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    out(['success'=>true,'order'=>$order]);
}
if ($action === 'admin_feedback') {if($user['role']!=='admin')out(['success'=>false,'message'=>'Admin access required.'],403);$res=$conn->query('SELECT f.feedback_id,u.email_phone,f.comment,f.submitted_at,MAX(CASE WHEN r.question_no=1 THEN r.rating END) r1,MAX(CASE WHEN r.question_no=2 THEN r.rating END) r2,MAX(CASE WHEN r.question_no=3 THEN r.rating END) r3,MAX(CASE WHEN r.question_no=4 THEN r.rating END) r4,MAX(CASE WHEN r.question_no=5 THEN r.rating END) r5 FROM feedback f JOIN users u ON u.user_id=f.customer_id LEFT JOIN feedback_ratings r ON r.feedback_id=f.feedback_id GROUP BY f.feedback_id ORDER BY f.submitted_at DESC');out(['success'=>true,'feedback'=>$res->fetch_all(MYSQLI_ASSOC)]);}
out(['success'=>false,'message'=>'Unknown action.'],404);
?>
