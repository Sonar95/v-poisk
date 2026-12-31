<?php
namespace Vpoisk;

require_once __DIR__ . '/ReportVisibility.php';

final class ReportStatus
{
    // Call inside a transaction while holding the resource row lock.
    public static function write($modx, int $id, string $status): void
    {
        $tv = $modx->getObject('modTemplateVar', ['name' => 'search_status']);
        if (!$tv) throw new \RuntimeException('Missing status TV');
        $tv->setValue($id, $status);
        if (!$tv->save()) throw new \RuntimeException('Cannot store status');
        // MODX removes the row for the default value (moderation).
        $row = ReportVisibility::lookup($modx, $id);
        if (!$row || ($row['status'] ?? 'moderation') !== $status) {
            throw new \RuntimeException('Status not saved');
        }
    }

    public static function change($modx, $resource, string $action, string $status = '', string $reason = ''): void
    {
        if (!ReportVisibility::isReport($resource) || !$modx->user->isAuthenticated('web')) {
            throw new \DomainException('Заявка недоступна.');
        }
        $id = (int)$resource->get('id');
        $admin = $modx->user->isMember('Administrator');
        if (!$modx->beginTransaction()) throw new \RuntimeException('Transaction failed');
        try {
            $row = ReportVisibility::lookup($modx, $id, true);
            if (!$row || $row['deleted'] || (!$admin && (int)$row['createdby'] !== (int)$modx->user->get('id'))) {
                throw new \DomainException('Заявка недоступна.');
            }
            $published = (int)$row['published'];
            switch ($action) {
                case 'moderate':
                    if (!$admin || !in_array($status, ['searching','found','moderation','rejected','closed'], true)) {
                        throw new \DomainException('Нет прав на изменение статуса.');
                    }
                    if ($status === 'rejected') {
                        if (trim($reason) === '' || mb_strlen($reason, 'UTF-8') > 5000) {
                            throw new \DomainException('Укажите причину отклонения (до 5000 символов).');
                        }
                        $tv = $modx->getObject('modTemplateVar', ['name' => 'deny_reason']);
                        if (!$tv) throw new \RuntimeException('Missing reason TV');
                        $tv->setValue($id, $reason);
                        if (!$tv->save()) throw new \RuntimeException('Cannot save reason');
                    }
                    if (in_array($status, ReportVisibility::PUBLIC_STATUSES, true)) $published = 1;
                    break;
                case 'hide':
                    $status = 'closed';
                    $published = 0;
                    break;
                case 'restore':
                    if ($published && $row['status'] !== 'closed') {
                        throw new \DomainException('Восстановить можно только скрытую заявку.');
                    }
                    $status = 'moderation';
                    $published = 1;
                    break;
                case 'change_status':
                    if (!ReportVisibility::visible($row) || !in_array($status, ReportVisibility::PUBLIC_STATUSES, true)) {
                        throw new \DomainException('Сначала необходимо одобрение модератора.');
                    }
                    break;
                default:
                    throw new \DomainException('Неизвестное действие.');
            }
            self::write($modx, $id, $status);
            $routesChanged = (int)$row['published'] !== $published;
            if ($routesChanged) {
                // Only this flag changes. Preserve URI, publishedon and feed order.
                $table = $modx->getTableName('modResource');
                if ($modx->exec("UPDATE $table SET published=$published WHERE id=$id") !== 1) {
                    throw new \RuntimeException('Publication flag not saved');
                }
            }
            if (!$modx->commit()) throw new \RuntimeException('Commit failed');
        } catch (\Throwable $error) {
            $modx->rollBack();
            throw $error;
        }
        ReportVisibility::afterChange($modx, $resource, $routesChanged);
    }
}
