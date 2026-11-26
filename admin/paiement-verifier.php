<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bumxpress.php';
admin_required();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/commandes.php?statut=pending');
}
require_csrf();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) {
    flash('Commande introuvable.', 'error');
    redirect('/admin/commandes.php?statut=pending');
}

$stmt = db()->prepare("SELECT * FROM orders WHERE id = ? AND payment_status IN ('pending','initiating')");
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    flash('Cette commande n’est plus en attente de paiement.', 'info');
    redirect('/admin/commandes.php?statut=all');
}
if (empty($order['provider_payin_id'])) {
    flash('Aucune référence Bumxpress ne permet de vérifier ce paiement.', 'error');
    redirect('/admin/commandes.php?statut=pending');
}

$beforeStatus = (string) $order['payment_status'];
$syncIssue = null;
$updated = sync_order_from_provider($order, $syncIssue);
$fresh = db()->prepare('SELECT payment_status FROM orders WHERE id = ?');
$fresh->execute([$id]);
$status = (string) ($fresh->fetchColumn() ?: $beforeStatus);

if ($status === 'paid') {
    flash('Bumxpress confirme le paiement. La commande est maintenant dans la liste des commandes payées.', 'success');
    redirect('/admin/commandes.php?statut=paid');
}
if ($status === 'failed') {
    flash('Bumxpress confirme l’échec du paiement. La commande a été déplacée dans les commandes échouées.', 'warning');
    redirect('/admin/commandes.php?statut=failed');
}
if ($status !== $beforeStatus || ($updated['payment_status'] ?? '') !== $beforeStatus) {
    flash('Le statut de la commande a été actualisé.', 'success');
} elseif ($syncIssue === 'amount_mismatch') {
    flash('Bumxpress indique un paiement terminé, mais le montant, la devise ou l’opérateur ne correspond pas à la commande. Le statut reste inchangé.', 'error');
} elseif ($syncIssue === 'provider_error') {
    flash('La vérification Bumxpress n’a pas abouti. Vérifiez les identifiants, le mode API et les journaux de l’hébergement.', 'error');
} else {
    flash('Bumxpress n’a pas retourné d’état final; la commande reste en attente.', 'warning');
}
redirect('/admin/commandes.php?statut=pending');
