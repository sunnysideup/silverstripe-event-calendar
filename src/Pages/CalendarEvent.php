<?php

/**
 * Calendar event page
 *
 * @author Aaron Carlino
 * @author Grant Heggie
 * @package silverstripe-event-calendar
 */

namespace UncleCheese\EventCalendar\Pages;

use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CheckboxSetField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldGroup;
use SilverStripe\Forms\LabelField;
use SilverStripe\Forms\ListboxField;
use SilverStripe\Forms\OptionsetField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\View\Requirements;

use UncleCheese\EventCalendar\Helpers\RecursionReader;
use UncleCheese\EventCalendar\Models\Region;
use UncleCheese\EventCalendar\Models\CalendarDateTime;
use UncleCheese\EventCalendar\Models\RecurringDayOfMonth;
use UncleCheese\EventCalendar\Models\RecurringDayOfWeek;
use UncleCheese\EventCalendar\Models\RecurringException;
use UncleCheese\EventCalendar\Pages\Calendar;
use SilverStripe\Assets\Image;

use SilverStripe\AssetAdmin\Forms\UploadField;
use \Page;

class CalendarEvent extends Page
{
    const RECUR_INTERVAL_DAILY = 1;

    const RECUR_INTERVAL_WEEKLY = 2;

    const RECUR_INTERVAL_MONTHLY = 3;

    private static $table_name = 'UncleCheese_CalendarEvent';

    private static $singular_name = 'Calendar event';

    private static $plural_name = 'Calendar events';

    private static $db = [
        'Location' => 'Text',
        'Recursion' => 'Boolean',
        'CustomRecursionType' => 'Int',
        'DailyInterval' => 'Int',
        'WeeklyInterval' => 'Int',
        'MonthlyInterval' => 'Int',
        'MonthlyRecursionType1' => 'Int',
        'MonthlyRecursionType2' => 'Int',
        'MonthlyIndex' => 'Int',
        'MonthlyDayOfWeek' => 'Int'
    ];

    private static $has_one = [
        'EventImage' => Image::class,
    ];

    private static $owns = [
        'EventImage',
    ];

    private static $has_many = [
        'DateTimes'		=> CalendarDateTime::class,
        'Exceptions'	=> RecurringException::class
    ];

    private static $many_many = [
        'Regions'		=> Region::class,
        'RecurringDaysOfWeek'	=> RecurringDayOfWeek::class,
        'RecurringDaysOfMonth'	=> RecurringDayOfMonth::class
    ];

    private static $cms_icon = "sunnysideup/silverstripe-event-calendar:client/dist/images/event-file.gif";

    private static $class_description = "An individual event entry";

    private static $datetime_class = CalendarDateTime::class;

    private static $can_be_root = false;

    public function getCMSFields()
    {
        $this->beforeUpdateCMSFields(function ($f) {
            Requirements::javascript('sunnysideup/silverstripe-event-calendar:client/dist/js/calendar_cms.js');
            Requirements::css('sunnysideup/silverstripe-event-calendar:client/dist/css/calendar_cms.css');

            // newer SiteTree versions scaffold all db fields / relations; remove them to avoid duplicates
            $f->removeByName([
                'Location',
                'Recursion',
                'CustomRecursionType',
                'DailyInterval',
                'WeeklyInterval',
                'MonthlyInterval',
                'MonthlyRecursionType1',
                'MonthlyRecursionType2',
                'MonthlyIndex',
                'MonthlyDayOfWeek',
                'EventImage',
                'DateTimes',
                'Exceptions',
                'Regions',
                'RecurringDaysOfWeek',
                'RecurringDaysOfMonth',
            ]);

            $f->addFieldsToTab(
                "Root.Main",
                [
                    TextField::create(
                        'Location',
                        _t(Calendar::class.'.LOCATIONDESCRIPTION', 'The location for this event')
                    )
                        ->setDescription('Try to use a location that Google Maps can find!'),
                    CheckboxSetField::create('Regions', 'Regions', Region::get()->map()),
                    UploadField::create(
                        'EventImage'
                    )
                ],
                'Content'
            );

            $dt = _t(self::class.'.DATESANDTIMES', 'Dates and Times');
            $recursion = _t(self::class.'.RECURSION', 'Recursion');

            $f->addFieldToTab(
                "Root.$dt",
                GridField::create(
                    'DateTimes',
                    _t(Calendar::class.'.DATETIMEDESCRIPTION', 'Add dates for this event'),
                    $this->DateTimes(),
                    GridFieldConfig_RecordEditor::create()
                )
            );

            $f->addFieldsToTab("Root.$recursion", [
                CheckboxField::create('Recursion', _t(self::class.'.REPEATEVENT', 'Repeat this event'))->addExtraClass('recursion'),
                OptionsetField::create(
                    'CustomRecursionType',
                    _t(self::class.'.DESCRIBEINTERVAL', 'Describe the interval at which this event recurs.'),
                    [
                        self::RECUR_INTERVAL_DAILY => _t(self::class.'.DAILY', 'Daily'),
                        self::RECUR_INTERVAL_WEEKLY => _t(self::class.'.WEEKLY', 'Weekly'),
                        self::RECUR_INTERVAL_MONTHLY => _t(self::class.'.MONTHLY', 'Monthly')
                    ]
                )->setHasEmptyDefault(true)
            ]);

            $f->addFieldToTab(
                "Root.$recursion",
                FieldGroup::create(
                    DropdownField::create(
                        'DailyInterval',
                        _t(self::class.'.EVERY', 'Every'),
                        array_combine(range(1, 10), range(1, 10))
                    ),
                    LabelField::create("days", _t(self::class.'.DAYS', ' day(s)'))
                )->addExtraClass('dailyinterval')
            );

            $f->addFieldToTab(
                "Root.$recursion",
                FieldGroup::create(
                    DropdownField::create(
                        'WeeklyInterval',
                        _t(self::class.'.EVERY', 'Every'),
                        array_combine(range(1, 10), range(1, 10))
                    ),
                    LabelField::create("weeks", _t(self::class.'.WEEKS', ' weeks'))
                )->addExtraClass('weeklyinterval')
            );

            $f->addFieldToTab(
                "Root.$recursion",
                ListboxField::create(
                    'RecurringDaysOfWeek',
                    _t(self::class.'.ONFOLLOWINGDAYS', 'On the following day(s)...'),
                    RecurringDayOfWeek::get()->map("ID", "Title")->toArray()
                )
            );

            $f->addFieldToTab(
                "Root.$recursion",
                FieldGroup::create(
                    DropdownField::create(
                        'MonthlyInterval',
                        _t(self::class.'.EVERY', 'Every'),
                        array_combine(range(1, 10), range(1, 10))
                    ),
                    LabelField::create("months", _t(self::class.'.MONTHS', ' month(s)'))
                )->addExtraClass('monthlyinterval')
            );

            $f->addFieldsToTab(
                "Root.$recursion",
                [
                    OptionsetField::create(
                        'MonthlyRecursionType1',
                        '',
                        ['1' => _t(self::class.'.ONTHESEDATES', 'On these date(s)...')]
                    )->setHasEmptyDefault(true),
                    ListboxField::create(
                        'RecurringDaysOfMonth',
                        '',
                        RecurringDayOfMonth::get()->map("ID", "Value")->toArray()
                    ),
                    OptionsetField::create(
                        'MonthlyRecursionType2',
                        '',
                        ['1' => _t(self::class.'.ONTHE', 'On the...')]
                    )->setHasEmptyDefault(true)
                ]
            );

            $f->addFieldToTab(
                "Root.$recursion",
                FieldGroup::create(
                    DropdownField::create('MonthlyIndex', '', [
                        '1' => _t(self::class.'.FIRST', 'First'),
                        '2' => _t(self::class.'.SECOND', 'Second'),
                        '3' => _t(self::class.'.THIRD', 'Third'),
                        '4' => _t(self::class.'.FOURTH', 'Fourth'),
                        '5' => _t(self::class.'.LAST', 'Last')
                    ])->setHasEmptyDefault(true),
                    DropdownField::create(
                        'MonthlyDayOfWeek',
                        '',
                        RecurringDayOfWeek::get()->map('Value', 'Title')->toArray()
                    )->setHasEmptyDefault(true),
                    LabelField::create("ofthemonth", _t(self::class.'.OFTHEMONTH', " of the month."))
                )->addExtraClass('monthlyindex')
            );
            $f->addFieldToTab(
                "Root.$recursion",
                GridField::create(
                    'Exceptions',
                    _t(self::class.'.ANYEXCEPTIONS', 'Any exceptions to this pattern? Add the dates below.'),
                    $this->Exceptions(),
                    GridFieldConfig_RecordEditor::create()
                )
            );
        });

        return parent::getCMSFields();
    }

    public function getRecursionReader()
    {
        return RecursionReader::create($this);
    }

    public function getDateTimeClass()
    {
        return $this->config()->datetime_class;
    }

    public function getCalendarWidget()
    {
        return $this->Parent()->getCalendarWidget();
    }
}
