<?php

/**
 * Date and time for a calendar event occurence
 *
 * @author Aaron Carlino
 * @author Grant Heggie
 * @package silverstripe-event-calendar
 */

namespace UncleCheese\EventCalendar\Models;

use DateTime;
use DateInterval;
use SilverStripe\ORM\DataList;
use Carbon\Carbon;
use SilverStripe\Control\Controller;
use SilverStripe\Forms\DateField;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TimeField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\Security\Security;
use SilverStripe\Security\Permission;
use UncleCheese\EventCalendar\Helpers\CalendarUtil;
use UncleCheese\EventCalendar\Pages\CalendarEvent;

use UncleCheese\EventCalendar\Models\CalendarAnnouncement;

class CalendarDateTime extends DataObject
{
    private static $table_name = 'UncleCheese_CalendarDateTime';

    private static $db = [
        'StartDate' => 'Date',
        'StartTime' => 'Time',
        'EndDate' => 'Date',
        'EndTime' => 'Time',
        'AllDay' => 'Boolean'
    ];

    private static $has_one = [
        'Event' => CalendarEvent::class
    ];

    private static $singular_name = "Event date and time";

    private static $plural_name = "Event dates and times";

    /**
     * @var string
     */
    private static $date_format_override = 'dmy';

    /**
     * @var string
     */
    private static $time_format_override;

    private static $default_sort = "StartDate ASC, StartTime ASC";

    private static $formatted_field_empty_string = '--';

    private static $time_range_separator = ' &mdash; ';

    /**
     * Set to the timezone offset (E.g. +12:00 for GMT+12). Must be in ISO 8601 format
     *
     * @config
     * @see http://php.net/manual/en/function.date.php
     * @var string
     */
    private static $offset = "+00:00";

    public function getCMSFields()
    {
        $fields = FieldList::create(
            DateField::create('StartDate', _t(self::class.'.STARTDATE', 'Start date')),
            DateField::create('EndDate', _t(self::class.'.ENDDATE', 'End date')),
            TimeField::create('StartTime', _t(self::class.'.STARTTIME', 'Start time')),
            TimeField::create('EndTime', _t(self::class.'.ENDTIME', 'End time')),
            CheckboxField::create('AllDay', _t(self::class.'.ALLDAY', 'This event lasts all day'))
        );

        $this->extend('updateCMSFields', $fields);

        return $fields;
    }

    public function summaryFields()
    {
        return [
            'FormattedStartDate' => _t(self::class.'.STARTDATE', 'Start date'),
            'FormattedEndDate' => _t(self::class.'.ENDDATE', 'End date'),
            'FormattedStartTime' => _t(self::class.'.STARTTIME', 'Start time'),
            'FormattedEndTime' => _t(self::class.'.ENDTIME', 'End time'),
            'FormattedAllDay' => _t(self::class.'.ALLDAY', 'All day'),
        ];
    }

    /**
     * @return string
     */
    public function Link()
    {
        return Controller::join_links($this->Event()->Link(), "?date=".$this->StartDate);
    }

    /**
     * @return string
     */
    public function getDateRange()
    {
        [$startDate, $endDate] = CalendarUtil::get_date_string($this->StartDate, $this->EndDate);
        $templateName = self::class .'\DateRange';
        return $this->customise(
            [
                'StartDate'	=> $startDate,
                'EndDate'	=> $endDate
            ]
        )->renderWith($templateName);
    }

    /**
     * @return string
     */
    public function getTimeRange()
    {
        $ret = CalendarUtil::format_time($this->obj('StartTime'));
        if ($this->EndTime) {
            $ret .= self::config()->time_range_separator . CalendarUtil::format_time($this->obj('EndTime'));
        }
        return DBField::create_field('HTMLFragment', $ret);
    }

    /**
     * @return bool
     */
    public function Announcement()
    {
        return $this instanceof CalendarAnnouncement;
    }

    /**
     * @return bool|DataList
     */
    public function getOtherDates()
    {
        if ($this->Announcement()) {
            return false;
        }

        if ($this->Event()->Recursion) {
            return $this->Event()->Parent()->getNextRecurringEvents($this->Event(), $this);
        }

        return self::get()->filter(
            [
                'EventID' => $this->EventID,
                'StartDate:Not' => $this->StartDate
            ]
        )->limit($this->Event()->Parent()->OtherDatesCount);
    }

    /**
     * @return string
     */
    public function MicroformatStart($offset = true)
    {
        if (!$this->StartDate) {
            return "";
        }
        $time = (!$this->AllDay && $this->StartTime) ? $this->StartTime : "00:00:00";
        return CalendarUtil::microformat($this->StartDate, $time, self::config()->offset);
    }

    /**
     * @return string
     */
    public function MicroformatEnd($offset = true)
    {
        if ($this->AllDay && $this->StartDate) {
            $time = "00:00:00";
            $date = new Carbon($this->StartDate);
            $date = $date->addDay()->toDateString();
        } else {
            $date = $this->EndDate ?: $this->StartDate;
            if ($this->EndTime && $this->StartTime) {
                $time = $this->EndTime;
            } else {
                $time = (!$this->EndTime && $this->StartTime) ? $this->StartTime : "00:00:00";
            }
        }
        return CalendarUtil::microformat($date, $time, self::config()->offset);
    }

    /**
     * @return string
     */
    public function ICSLink()
    {
        $icsStart = $this->getICSTimestamp($this->StartDate, $this->StartTime);
        if ($this->EndDate) {
            $icsEnd = $this->getICSTimestamp($this->EndDate, $this->EndTime ?: $this->StartTime);
        } else {
            $icsEnd = $icsStart;
        }
        if ($this->Feed) {
            return Controller::join_links(
                $this->Calendar()->Link(),
                "ics",
                $this->ID,
                $icsStart . "-" . $icsEnd,
                "?title=" . urlencode((string) $this->Title)
            );
        }
        if ($this->Announcement()) {
            return Controller::join_links(
                $this->Calendar()->Link(),
                "ics",
                "announcement-" . $this->ID,
                $icsStart . "-" . $icsEnd
            );
        }
        return Controller::join_links(
            $this->Event()->Parent()->Link(),
            "ics",
            $this->Event()->ID,
            $icsStart . "-" . $icsEnd
        );
    }

    /**
     * @param string|null $date Y-m-d
     * @param string|null $time H:i:s
     * @return string e.g. 20240315T093000
     */
    protected function getICSTimestamp($date, $time): string
    {
        $timestamp = strtotime(trim((string) $date . ' ' . ((string) $time ?: '00:00:00')));
        if (!$timestamp) {
            $timestamp = time();
        }

        return date('Ymd\THis', $timestamp);
    }

    /**
     * Title used for the RSS feed of the calendar
     *
     * @return string
     */
    public function getRSSItemTitle()
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags((string) $this->getDateRange()))) . ' : ' . $this->getTitle();
    }

    /**
     * Description used for the RSS feed of the calendar
     *
     * @return string
     */
    public function getRSSItemDescription()
    {
        return $this->getContent();
    }

    /**
     * @return string
     */
    public function getFormattedStartDate()
    {
        if (!$this->StartDate) {
            return $this->config()->formatted_field_empty_string;
        }
        return CalendarUtil::get_date_format() == "mdy"
            ? $this->obj('StartDate')->Format('MM-dd-yyyy')
            : $this->obj('StartDate')->Format('dd-MM-yyyy');
    }

    /**
     * @return string
     */
    public function getFormattedEndDate()
    {
        if (!$this->EndDate) {
            return $this->config()->formatted_field_empty_string;
        }
        return CalendarUtil::get_date_format() == "mdy"
            ? $this->obj('EndDate')->Format('MM-dd-yyyy')
            : $this->obj('EndDate')->Format('dd-MM-yyyy');
    }

    /**
     * @return string
     */
    public function getFormattedStartTime()
    {
        if (!$this->StartTime) {
            return $this->config()->formatted_field_empty_string;
        }
        return CalendarUtil::get_time_format() == "12"
            ? $this->obj('StartTime')->Nice()
            : Carbon::createFromTimeString($this->StartTime)->format('H:i');
    }

    /**
     * @return string
     */
    public function getFormattedEndTime()
    {
        if (!$this->EndTime) {
            return $this->config()->formatted_field_empty_string;
        }
        return CalendarUtil::get_time_format() == "12"
            ? $this->obj('EndTime')->Nice()
            : Carbon::createFromTimeString($this->EndTime)->format('H:i');
    }

    /**
     * @return string
     */
    public function getFormattedAllDay()
    {
        return $this->AllDay == 1 ? _t(self::class.'.YES', 'Yes') : _t(self::class.'.NO', 'No');
    }

    /**
     * @return string
     */
    public function getTitle()
    {
        return $this->Event()->Title;
    }

    /**
     * @return string
     */
    public function getContent()
    {
        return $this->Event()->Content;
    }

    /**
     * @return array
     */
    public function getAllDatesInRange()
    {
        if (!$this->StartDate) {
            return [];
        }
        $start = new DateTime($this->StartDate);
        $end = new DateTime($this->EndDate ?: $this->StartDate);
        $end = $end->getTimestamp();

        $dates = [];
        $max = 3660;
        do {
            $dates[] = $start->format('Y-m-d');
            $start->add(new DateInterval('P1D'));
        } while ($start->getTimestamp() <= $end && --$max > 0);

        return $dates;
    }

    /**
     * @return bool
     */
    public function canCreate($member = null, $context = [])
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }
        $extended = $this->extendedCan(__FUNCTION__, $member);
        if ($extended !== null) {
            return $extended;
        }
        return Permission::check('CMS_ACCESS_CMSMain', 'any', $member);
    }

    /**
     * @return bool
     */
    public function canEdit($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }
        $extended = $this->extendedCan(__FUNCTION__, $member);
        if ($extended !== null) {
            return $extended;
        }
        return Permission::check('CMS_ACCESS_CMSMain', 'any', $member);
    }

    /**
     * @return bool
     */
    public function canDelete($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }
        $extended = $this->extendedCan(__FUNCTION__, $member);
        if ($extended !== null) {
            return $extended;
        }
        return Permission::check('CMS_ACCESS_CMSMain', 'any', $member);
    }

    /**
     * @return bool
     */
    public function canView($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }
        $extended = $this->extendedCan(__FUNCTION__, $member);
        if ($extended !== null) {
            return $extended;
        }
        return Permission::check('CMS_ACCESS_CMSMain', 'any', $member);
    }
}
