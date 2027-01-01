<?php

namespace KrrishHalder\LaravelMonday\Enums;

/**
 * monday.com's column types. Some, such as name, subtasks and formula, are
 * read-only and can't be created through the API.
 */
enum ColumnType: string
{
    case AutoNumber = 'auto_number';
    case BoardRelation = 'board_relation';
    case Button = 'button';
    case Checkbox = 'checkbox';
    case ColorPicker = 'color_picker';
    case Country = 'country';
    case CreationLog = 'creation_log';
    case Date = 'date';
    case Dependency = 'dependency';
    case DirectDoc = 'direct_doc';
    case Doc = 'doc';
    case Dropdown = 'dropdown';
    case Email = 'email';
    case File = 'file';
    case Formula = 'formula';
    case Group = 'group';
    case Hour = 'hour';
    case Integration = 'integration';
    case ItemAssignees = 'item_assignees';
    case ItemId = 'item_id';
    case LastUpdated = 'last_updated';
    case Link = 'link';
    case Location = 'location';
    case LongText = 'long_text';
    case Mirror = 'mirror';
    case Name = 'name';
    case Numbers = 'numbers';
    case People = 'people';
    case Person = 'person';
    case Phone = 'phone';
    case Progress = 'progress';
    case Rating = 'rating';
    case Status = 'status';
    case Subtasks = 'subtasks';
    case Tags = 'tags';
    case Team = 'team';
    case Text = 'text';
    case TimeTracking = 'time_tracking';
    case Timeline = 'timeline';
    case Unsupported = 'unsupported';
    case Vote = 'vote';
    case Week = 'week';
    case WorldClock = 'world_clock';
}
