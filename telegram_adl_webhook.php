<?php
/* PATCH 226: Dedicated webhook for @Adlocampos_bot ADL supply approvals. */
require_once __DIR__ . '/helpers/bootstrap.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/admin_supplies.php';
require_once __DIR__ . '/helpers/telegram_adl.php';

date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok'=>false,'message'=>'POST only']);
    exit;
}

$config = telegramAdlConfig();
$expectedSecret = (string)($config['webhook_secret'] ?? '');
$providedSecret = trim((string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''));
if ($expectedSecret === '' || $providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'message'=>'Invalid webhook secret']);
    exit;
}
if ((string)($config['bot_token'] ?? '') === '' || (string)($config['action_secret'] ?? '') === '') {
    http_response_code(503);
    echo json_encode(['ok'=>false,'message'=>'ADL Telegram bot is not fully configured']);
    exit;
}

try {
    supply_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'message'=>'Supply database setup failed']);
    exit;
}
if (!telegramAdlEnsureTables($conn) || !telegramPmmdEnsureTables($conn)) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'message'=>'ADL Telegram database setup failed']);
    exit;
}

$raw = file_get_contents('php://input');
$update = json_decode((string)$raw, true);
if (!is_array($update)) {
    http_response_code(400);
    echo json_encode(['ok'=>false,'message'=>'Invalid Telegram update']);
    exit;
}

function telegramAdlWebhookSendHelp($chatId) {
    $text = "<b>ORDESK ADL Approval Bot</b>\n\n"
        . "Link your ADL account from ORDESK first.\n\n"
        . "Commands:\n"
        . "/status — check linked ADL account\n"
        . "/unlink — disconnect this Telegram account\n"
        . "/cancel — cancel the current ADL text entry\n"
        . "/help — show this guide";
    telegramAdlSendText($chatId, $text);
}

function telegramAdlWebhookPreviewDecline($chatId, $pending, $note) {
    $requestId = intval($pending['request_id'] ?? 0);
    $pendingId = intval($pending['id'] ?? 0);
    $markup = ['inline_keyboard'=>[[
        ['text'=>'Confirm Decline','callback_data'=>telegramAdlBuildCallbackData('df',$requestId,(string)$pendingId)],
        ['text'=>'Cancel','callback_data'=>telegramAdlBuildCallbackData('cx',$requestId,(string)$pendingId)]
    ]]];
    $url = telegramAdlOpenUrl($requestId);
    if ($url !== '') $markup['inline_keyboard'][] = [['text'=>'Open in ORDESK','url'=>$url]];
    return telegramAdlApiRequest('sendMessage',[
        'chat_id'=>(string)$chatId,
        'text'=>"<b>Review Decline Reason</b>\n\n".telegramAdlHtml($note)."\n\nThis note will be shown to the Branch. Confirm only when final.",
        'parse_mode'=>'HTML',
        'disable_web_page_preview'=>true,
        'reply_markup'=>$markup
    ]);
}


function telegramAdlWebhookRefreshReview($conn, $review, $page=1) {
    if (!$review) return null;
    return telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewListPayload($conn,$review,$page));
}

$message = $update['message'] ?? null;
if (is_array($message)) {
    $chat = $message['chat'] ?? [];
    $from = $message['from'] ?? [];
    $chatId = (string)intval($chat['id'] ?? 0);
    $chatType = strtolower(trim((string)($chat['type'] ?? '')));
    $telegramUserId = intval($from['id'] ?? 0);
    $text = trim((string)($message['text'] ?? ''));

    if ($chatId !== '0' && $text !== '') {
        if (preg_match('/^\/(?:start|link)(?:@\w+)?(?:\s+([A-Za-z0-9_-]+))?$/i', $text, $matches)) {
            $code = strtoupper(trim((string)($matches[1] ?? '')));
            if ($code === '') {
                telegramAdlWebhookSendHelp($chatId);
            } elseif (strpos($code, 'ADL') !== 0) {
                telegramAdlSendText($chatId, 'This bot accepts ADL link codes only. Open ADL Telegram Link inside ORDESK.');
            } else {
                $linkResult = telegramAdlUseLinkCode($conn, $code, $from, $chat);
                if (!empty($linkResult['ok'])) {
                    telegramAdlSendText($chatId, "<b>ADL Telegram Linked</b>\n\n".telegramAdlHtml($linkResult['message'])."\n\nNew Branch supply requests will appear here with secured Approve and Decline actions.");
                    $link = telegramAdlGetLinkByTelegramUser($conn, $telegramUserId);
                    if ($link) telegramAdlSendPendingRequests($conn, $link, 20);
                } else {
                    telegramAdlSendText($chatId, "<b>ADL Link Failed</b>\n\n".telegramAdlHtml($linkResult['message'] ?? 'Unable to link account.'));
                }
            }
        } elseif (preg_match('/^\/status(?:@\w+)?$/i', $text)) {
            $link = telegramAdlGetLinkByTelegramUser($conn, $telegramUserId);
            if ($link && ($chatType !== 'private' || (string)$link['chat_id'] !== $chatId)) {
                telegramAdlSendText($chatId, 'Use the private Telegram chat linked to your ORDESK ADL account.');
            } elseif ($link) {
                telegramAdlSendText($chatId, "<b>ORDESK ADL Link Active</b>\n\nUser: ".telegramAdlHtml($link['full_name'] ?? '-')."\nEmail: ".telegramAdlHtml($link['email'] ?? '-')."\nDepartment: ADL");
            } else {
                telegramAdlSendText($chatId, 'This Telegram account is not linked to an active ORDESK ADL user.');
            }
        } elseif (preg_match('/^\/unlink(?:@\w+)?$/i', $text)) {
            $link = telegramAdlGetLinkByTelegramUser($conn, $telegramUserId);
            if ($link && ($chatType !== 'private' || (string)$link['chat_id'] !== $chatId)) {
                telegramAdlSendText($chatId, 'Use the private Telegram chat linked to your ORDESK ADL account.');
            } elseif ($link && telegramAdlUnlinkUser($conn, intval($link['user_id'] ?? 0))) {
                telegramAdlSendText($chatId, 'Telegram has been disconnected from your ORDESK ADL account.');
            } else {
                telegramAdlSendText($chatId, 'No active ORDESK ADL Telegram link was found.');
            }
        } elseif (preg_match('/^\/cancel(?:@\w+)?$/i', $text)) {
            $link = telegramAdlGetLinkByTelegramUser($conn, $telegramUserId);
            if ($link && ($chatType !== 'private' || (string)$link['chat_id'] !== $chatId)) {
                telegramAdlSendText($chatId, 'Use the private Telegram chat linked to your ORDESK ADL account.');
            } else {
                $review = $link ? telegramAdlGetItemReview($conn,$telegramUserId) : null;
                if ($review && in_array(strtoupper((string)$review['state']),['WAITING_ITEM_REASON','WAITING_ITEM_QTY'],true)) {
                    telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);
                    $review=telegramAdlGetItemReview($conn,$telegramUserId,intval($review['request_id']));
                    telegramAdlWebhookRefreshReview($conn,$review,1);
                    telegramAdlSendText($chatId,'Item change cancelled. Your review is still open.');
                } else {
                    $pending = $link ? telegramAdlGetPendingDecline($conn, $telegramUserId) : null;
                    if ($pending) {
                        telegramAdlClearPendingDecline($conn, $telegramUserId, intval($pending['request_id']));
                        telegramAdlRefreshRequestMessages($conn, intval($pending['request_id']));
                        telegramAdlSendText($chatId, 'ADL decline entry cancelled. The supply request is still waiting for a decision.');
                    } else {
                        telegramAdlSendText($chatId, 'No pending ADL text entry was found.');
                    }
                }
            }
        } elseif (preg_match('/^\/help(?:@\w+)?$/i', $text)) {
            telegramAdlWebhookSendHelp($chatId);
        } else {
            $link = telegramAdlGetLinkByTelegramUser($conn, $telegramUserId);
            $review = $link ? telegramAdlGetItemReview($conn,$telegramUserId) : null;
            $reviewState = strtoupper((string)($review['state'] ?? ''));
            if ($link && $review && in_array($reviewState,['WAITING_ITEM_REASON','WAITING_ITEM_QTY'],true)) {
                if ($chatType !== 'private' || (string)$link['chat_id'] !== $chatId) {
                    telegramAdlSendText($chatId,'Send item review input only in your linked private ADL bot chat.');
                } else {
                    $request=telegramAdlGetRequest($conn,intval($review['request_id']),false); $itemId=intval($review['current_request_item_id']??0);
                    if (!$request || strtoupper((string)$request['status'])!=='PENDING_ADL_APPROVAL') {
                        telegramAdlClearItemReview($conn,$telegramUserId,intval($review['request_id'])); telegramAdlRefreshRequestMessages($conn,intval($review['request_id'])); telegramAdlSendText($chatId,'This request has already been processed.');
                    } elseif ($reviewState==='WAITING_ITEM_REASON') {
                        if ($text==='' || strlen($text)>500) telegramAdlSendText($chatId,'Decline reason must be 1 to 500 characters.');
                        else { $save=telegramAdlUpdateReviewItem($conn,intval($review['id']),$itemId,'DECLINED',0,$text); if(!empty($save['ok'])){telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);$review=telegramAdlGetItemReview($conn,$telegramUserId,intval($review['request_id']));telegramAdlWebhookRefreshReview($conn,$review,telegramAdlReviewPageForItem(telegramAdlGetReviewItems($conn,intval($review['id'])),$itemId,5));telegramAdlSendText($chatId,'Item marked Declined. Review the summary, then Confirm Decision when ready.');}else telegramAdlSendText($chatId,(string)$save['message']); }
                    } else {
                        $numeric=str_replace([',',' '],'',$text); $qty=is_numeric($numeric)?(float)$numeric:0; $save=telegramAdlUpdateReviewItem($conn,intval($review['id']),$itemId,'ADJUSTED',$qty,'');
                        if(!empty($save['ok'])){telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);$review=telegramAdlGetItemReview($conn,$telegramUserId,intval($review['request_id']));telegramAdlWebhookRefreshReview($conn,$review,telegramAdlReviewPageForItem(telegramAdlGetReviewItems($conn,intval($review['id'])),$itemId,5));telegramAdlSendText($chatId,'Approved quantity updated. Review the summary, then Confirm Decision when ready.');}else telegramAdlSendText($chatId,(string)$save['message'].' Use /cancel to go back.');
                    }
                }
            } else {
                $pending = $link ? telegramAdlGetPendingDecline($conn, $telegramUserId) : null;
            if ($link && $pending) {
                if ($chatType !== 'private' || (string)$link['chat_id'] !== $chatId) {
                    telegramAdlSendText($chatId, 'Send the decline reason only in your linked private ADL bot chat.');
                } else {
                    $request = telegramAdlGetRequest($conn, intval($pending['request_id']), false);
                    if (!$request || strtoupper((string)$request['status']) !== 'PENDING_ADL_APPROVAL') {
                        telegramAdlClearPendingDecline($conn, $telegramUserId, intval($pending['request_id']));
                        telegramAdlRefreshRequestMessages($conn, intval($pending['request_id']));
                        telegramAdlSendText($chatId, 'This request has already been processed. No decline note was saved.');
                    } elseif (strlen($text) > 1000) {
                        telegramAdlSendText($chatId, 'Decline reason is too long. Keep it within 1,000 characters.');
                    } elseif (telegramAdlSetPendingNote($conn, intval($pending['id']), $text)) {
                        $updated = telegramAdlGetPendingDecline($conn, $telegramUserId, intval($pending['request_id']), intval($pending['id']));
                        if ($updated) telegramAdlWebhookPreviewDecline($chatId, $updated, $text);
                        else telegramAdlSendText($chatId, 'The decline session expired before confirmation. Tap Decline on the request and try again.');
                    } else {
                        telegramAdlSendText($chatId, 'Unable to save the decline reason. Tap Decline again and retry.');
                    }
                }
            }
            }
        }
    }
    echo json_encode(['ok'=>true]);
    exit;
}

$callback = $update['callback_query'] ?? null;
if (is_array($callback)) {
    $callbackId = (string)($callback['id'] ?? '');
    $from = $callback['from'] ?? [];
    $telegramUserId = intval($from['id'] ?? 0);
    $callbackData = (string)($callback['data'] ?? '');
    $messageInfo = $callback['message'] ?? [];
    $chatId = (string)intval($messageInfo['chat']['id'] ?? 0);
    $messageId = intval($messageInfo['message_id'] ?? 0);

    $verified = telegramAdlVerifyCallbackData($callbackData);
    if (!$verified) {
        telegramAdlAnswerCallback($callbackId, 'Invalid or expired ADL action.', true);
        echo json_encode(['ok'=>true]);
        exit;
    }
    $link = telegramAdlGetLinkByTelegramUser($conn, $telegramUserId);
    if (!$link) {
        telegramAdlAnswerCallback($callbackId, 'Link your active ADL account in ORDESK first.', true);
        echo json_encode(['ok'=>true]);
        exit;
    }
    if ((string)$link['chat_id'] !== $chatId) {
        telegramAdlAnswerCallback($callbackId, 'This action is not valid in this chat.', true);
        echo json_encode(['ok'=>true]);
        exit;
    }

    $requestId = intval($verified['request_id']);
    $action = $verified['action'];
    $request = telegramAdlGetRequest($conn, $requestId, false);
    if (!$request || strtoupper((string)$request['status']) !== 'PENDING_ADL_APPROVAL') {
        telegramAdlAnswerCallback($callbackId, 'This request has already been processed.', true);
        telegramAdlClearPendingDecline($conn, $telegramUserId, $requestId);
        telegramAdlClearItemReview($conn, $telegramUserId, $requestId);
        telegramAdlRefreshRequestMessages($conn, $requestId);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($action === 'ap') {
        /* PATCH 248: Telegram Approve is a one-tap final ADL decision, matching PMMD behavior. */
        $result = telegramAdlApplyDecision($conn, $requestId, 'APPROVE', '', $link, 'TELEGRAM', false);
        telegramAdlAnswerCallback($callbackId, (string)($result['message'] ?? 'ORDESK action processed.'), empty($result['ok']));
        if (!empty($result['ok'])) telegramAdlRefreshRequestMessages($conn, $requestId);
    } elseif ($action === 'ac') {
        /* Backward compatibility for old Telegram messages that already show Confirm Approve. */
        $result = telegramAdlApplyDecision($conn, $requestId, 'APPROVE', '', $link, 'TELEGRAM', false);
        telegramAdlAnswerCallback($callbackId, (string)($result['message'] ?? 'ORDESK action processed.'), empty($result['ok']));
        if (!empty($result['ok'])) telegramAdlRefreshRequestMessages($conn, $requestId);
    } elseif ($action === 'rv') {
        $review=telegramAdlStartItemReview($conn,$link,$requestId,$messageId);
        if(!$review){telegramAdlAnswerCallback($callbackId,'Unable to start item review.',true);}else{telegramAdlAnswerCallback($callbackId,'Review opened. Change only the exceptions.',false);telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewListPayload($conn,$review,1));}
    } elseif ($action === 'rp') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$page=max(1,intval($verified['extra']));
        if(!$review)telegramAdlAnswerCallback($callbackId,'Review expired. Tap Review Items again.',true);else{telegramAdlAnswerCallback($callbackId,'',false);telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewListPayload($conn,$review,$page));}
    } elseif ($action === 'ri') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$itemId=intval($verified['extra']);$payload=$review?telegramAdlReviewItemPayload($conn,$review,$itemId):null;
        if(!$review||!$payload)telegramAdlAnswerCallback($callbackId,'Review item is no longer available.',true);else{telegramAdlAnswerCallback($callbackId,'',false);telegramAdlSendReviewPayload($conn,$review,$payload);}
    } elseif ($action === 'ra') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$itemId=intval($verified['extra']);
        if(!$review)telegramAdlAnswerCallback($callbackId,'Review expired.',true);else{$save=telegramAdlUpdateReviewItem($conn,intval($review['id']),$itemId,'APPROVED');telegramAdlAnswerCallback($callbackId,(string)$save['message'],empty($save['ok']));if(!empty($save['ok'])){telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);$review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewListPayload($conn,$review,telegramAdlReviewPageForItem(telegramAdlGetReviewItems($conn,intval($review['id'])),$itemId,5)));}}
    } elseif ($action === 'rd') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$itemId=intval($verified['extra']);$payload=$review?telegramAdlReviewDeclineReasonPayload($conn,$review,$itemId):null;
        if(!$review||!$payload)telegramAdlAnswerCallback($callbackId,'Review item is no longer available.',true);else{telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);telegramAdlAnswerCallback($callbackId,'Choose a decline reason.',false);telegramAdlSendReviewPayload($conn,$review,$payload);}
    } elseif ($action === 'rr') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$extra=(string)$verified['extra'];$parts=explode('-',$extra,2);$itemId=intval($parts[0]??0);$reasonCode=strtolower(trim((string)($parts[1]??'')));
        $reasonMap=['na'=>'Not approved','nn'=>'Not needed','ir'=>'Incorrect request'];
        $payload=$review?telegramAdlReviewItemPayload($conn,$review,$itemId):null;
        if(!$review||!$payload||$itemId<=0)telegramAdlAnswerCallback($callbackId,'Review item is no longer available.',true);
        elseif($reasonCode==='ot'){
            telegramAdlSetReviewState($conn,intval($review['id']),'WAITING_ITEM_REASON',$itemId);telegramAdlAnswerCallback($callbackId,'Type a short reason in this chat.',false);
            $items=telegramAdlGetReviewItems($conn,intval($review['id']));$target=null;foreach($items as $it)if(intval($it['request_item_id'])===$itemId){$target=$it;break;}
            if($target)telegramAdlSendText($chatId,"<b>Other Decline Reason</b>\n\n<b>".telegramAdlHtml($target['item_description'])."</b>\nType a short reason. The Branch will see this exact note.\n\nSend /cancel to go back.");
        }elseif(isset($reasonMap[$reasonCode])){
            $save=telegramAdlUpdateReviewItem($conn,intval($review['id']),$itemId,'DECLINED',0,$reasonMap[$reasonCode]);telegramAdlAnswerCallback($callbackId,(string)$save['message'],empty($save['ok']));
            if(!empty($save['ok'])){telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);$review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewListPayload($conn,$review,telegramAdlReviewPageForItem(telegramAdlGetReviewItems($conn,intval($review['id'])),$itemId,5)));}
        }else telegramAdlAnswerCallback($callbackId,'Choose a valid decline reason.',true);
    } elseif ($action === 'rq') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$itemId=intval($verified['extra']);$payload=$review?telegramAdlReviewItemPayload($conn,$review,$itemId):null;
        if(!$review||!$payload)telegramAdlAnswerCallback($callbackId,'Review item is no longer available.',true);else{telegramAdlSetReviewState($conn,intval($review['id']),'WAITING_ITEM_QTY',$itemId);telegramAdlAnswerCallback($callbackId,'Type the approved quantity in this chat.',false);$items=telegramAdlGetReviewItems($conn,intval($review['id']));$target=null;foreach($items as $it)if(intval($it['request_item_id'])===$itemId){$target=$it;break;}if($target){$rq=(float)$target['requested_qty'];$rqText=abs($rq-round($rq))<.00001?number_format($rq,0):number_format($rq,2);telegramAdlSendText($chatId,"<b>Adjust Approved Quantity</b>\n\n".telegramAdlHtml($target['item_description'])."\nRequested: <b>{$rqText} ".telegramAdlHtml($target['uom'])."</b>\nType the quantity ADL approves (greater than 0, up to {$rqText}).\n\nSend /cancel to go back.");}}
    } elseif ($action === 'rb') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);$page=max(1,intval($verified['extra']));if(!$review)telegramAdlAnswerCallback($callbackId,'Review expired.',true);else{telegramAdlSetReviewState($conn,intval($review['id']),'REVIEWING',0);telegramAdlAnswerCallback($callbackId,'',false);$review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewListPayload($conn,$review,$page));}
    } elseif ($action === 'rs') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);
        if(!$review)telegramAdlAnswerCallback($callbackId,'Review expired. Tap Review Items again.',true);
        elseif(strtoupper((string)$review['state'])!=='REVIEWING'){
            $items=telegramAdlGetReviewItems($conn,intval($review['id']));$currentId=intval($review['current_request_item_id']??0);$itemName='this item';foreach($items as $it)if(intval($it['request_item_id'])===$currentId){$itemName=(string)$it['item_description'];break;}
            telegramAdlAnswerCallback($callbackId,'Finish the '.telegramAdlClip($itemName,80).' decision first.',true);
        }else{telegramAdlAnswerCallback($callbackId,'Review the final summary before sending.',false);telegramAdlSendReviewPayload($conn,$review,telegramAdlReviewConfirmPayload($conn,$review));}
    } elseif ($action === 'rf') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);
        if(!$review)telegramAdlAnswerCallback($callbackId,'Review expired. Tap Review Items again.',true);
        elseif(strtoupper((string)$review['state'])!=='REVIEWING'){
            $items=telegramAdlGetReviewItems($conn,intval($review['id']));$currentId=intval($review['current_request_item_id']??0);$itemName='current item';foreach($items as $it)if(intval($it['request_item_id'])===$currentId){$itemName=(string)$it['item_description'];break;}
            telegramAdlAnswerCallback($callbackId,'Finish the '.telegramAdlClip($itemName,80).' decision first.',true);
        }else{$result=telegramAdlApplyItemReview($conn,$review,$link,'TELEGRAM');telegramAdlAnswerCallback($callbackId,(string)($result['message']??'Decision processed.'),empty($result['ok']));if(!empty($result['ok'])){$sum=(array)($result['summary']??[]);$exceptions=(array)($result['exceptions']??[]);$finalText="<b>ADL Decision Submitted</b>\n\n".telegramAdlHtml($request['request_no'])."\n✅ Approved: <b>".intval($sum['approved']??0)."</b>  •  ✏️ Adjusted: <b>".intval($sum['adjusted']??0)."</b>  •  ❌ Declined: <b>".intval($sum['declined']??0)."</b>";if($exceptions){$finalText.="\n\n<b>Changes</b>";foreach($exceptions as $exception)$finalText.="\n• ".telegramAdlHtml($exception);}$finalText.="\n\n".telegramAdlHtml((string)$result['message']);telegramAdlApiRequest('editMessageText',['chat_id'=>$chatId,'message_id'=>$messageId,'text'=>$finalText,'parse_mode'=>'HTML','disable_web_page_preview'=>true,'reply_markup'=>['inline_keyboard'=>[]]]);}}
    } elseif ($action === 'rc') {
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$requestId);if($review)telegramAdlClearItemReview($conn,$telegramUserId,$requestId);telegramAdlAnswerCallback($callbackId,'Item review cancelled. The request is still waiting for ADL.',false);
    } elseif ($action === 'dc') {
        telegramAdlClearItemReview($conn,$telegramUserId,$requestId);
        $pending = telegramAdlStartDecline($conn, $link, $requestId, $messageId);
        if (!$pending) {
            telegramAdlAnswerCallback($callbackId, 'Unable to start decline entry.', true);
        } else {
            telegramAdlAnswerCallback($callbackId, 'Type the decline reason in this chat.', false);
            telegramAdlSendText($chatId, "<b>Decline Reason Required</b>\n\nReply with the reason for declining <b>".telegramAdlHtml($request['request_no'])."</b>.\n\nThe Branch will see your exact note. Send /cancel to stop.");
        }
    } elseif ($action === 'df') {
        $pendingId = intval($verified['extra']);
        $pending = telegramAdlGetPendingDecline($conn, $telegramUserId, $requestId, $pendingId);
        if (!$pending || strtoupper((string)$pending['state']) !== 'READY_CONFIRM' || trim((string)$pending['decline_note']) === '') {
            telegramAdlAnswerCallback($callbackId, 'Decline session expired. Tap Decline and enter the reason again.', true);
            telegramAdlRefreshRequestMessages($conn, $requestId);
        } else {
            $declineNote = trim((string)$pending['decline_note']);
            $result = telegramAdlApplyDecision($conn, $requestId, 'DECLINE', $declineNote, $link, 'TELEGRAM', false);
            if (!empty($result['ok'])) {
                telegramAdlAnswerCallback($callbackId, 'Request declined successfully.', false);
                telegramAdlRefreshRequestMessages($conn, $requestId);
                $finalText = "<b>Request Declined</b>

"
                    . telegramAdlHtml((string)($request['request_no'] ?? 'Supply Request'))
                    . "

<b>Reason</b>
" . telegramAdlHtml($declineNote)
                    . "

The Branch can now view this ADL note in ORDESK.";
                $edited = telegramAdlApiRequest('editMessageText',[
                    'chat_id'=>$chatId,
                    'message_id'=>$messageId,
                    'text'=>$finalText,
                    'parse_mode'=>'HTML',
                    'disable_web_page_preview'=>true,
                    'reply_markup'=>['inline_keyboard'=>[]]
                ]);
                if (empty($edited['ok'])) {
                    telegramAdlApiRequest('editMessageReplyMarkup',['chat_id'=>$chatId,'message_id'=>$messageId,'reply_markup'=>['inline_keyboard'=>[]]]);
                    telegramAdlSendText($chatId, $finalText);
                }
            } else {
                $message = trim((string)($result['message'] ?? 'Unable to save the decline decision.'));
                error_log('ORDESK ADL Telegram decline failed for request '.$requestId.': '.$message);
                telegramAdlAnswerCallback($callbackId, $message, true);
            }
        }
    } elseif ($action === 'cx') {
        telegramAdlClearPendingDecline($conn, $telegramUserId, $requestId);
        telegramAdlRefreshRequestMessages($conn, $requestId);
        telegramAdlAnswerCallback($callbackId, 'Action cancelled. Request is still pending.', false);
    }
    echo json_encode(['ok'=>true]);
    exit;
}

echo json_encode(['ok'=>true]);
?>
