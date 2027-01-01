<?php

namespace KrrishHalder\LaravelMonday\Enums;

/**
 * The board events a webhook can subscribe to.
 */
enum WebhookEvent: string
{
    /** Any column value changed. */
    case ChangeColumnValue = 'change_column_value';

    /** An item's name changed. */
    case ChangeName = 'change_name';

    /** One column's value changed. Pass ['columnId' => ...] as the config. */
    case ChangeSpecificColumnValue = 'change_specific_column_value';

    /** A status column's value changed. */
    case ChangeStatusColumnValue = 'change_status_column_value';

    /** A subitem's column value changed. */
    case ChangeSubitemColumnValue = 'change_subitem_column_value';

    /** A subitem's name changed. */
    case ChangeSubitemName = 'change_subitem_name';

    /** A column was added. */
    case CreateColumn = 'create_column';

    /** An item was created. */
    case CreateItem = 'create_item';

    /** A subitem was created. */
    case CreateSubitem = 'create_subitem';

    /** An update was posted on a subitem. */
    case CreateSubitemUpdate = 'create_subitem_update';

    /** An update was posted on an item. */
    case CreateUpdate = 'create_update';

    /** An update was deleted. */
    case DeleteUpdate = 'delete_update';

    /** An update was edited. */
    case EditUpdate = 'edit_update';

    /** An item was archived. */
    case ItemArchived = 'item_archived';

    /** An item was deleted. */
    case ItemDeleted = 'item_deleted';

    /** An item moved to another group. */
    case ItemMovedToAnyGroup = 'item_moved_to_any_group';

    /** An item moved to one group. Pass ['groupId' => ...] as the config. */
    case ItemMovedToSpecificGroup = 'item_moved_to_specific_group';

    /** An archived or deleted item was restored. */
    case ItemRestored = 'item_restored';

    /** A subitem moved to another parent item. */
    case MoveSubitem = 'move_subitem';

    /** A subitem was archived. */
    case SubitemArchived = 'subitem_archived';

    /** A subitem was deleted. */
    case SubitemDeleted = 'subitem_deleted';
}
