<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Scheduled housekeeping
    |--------------------------------------------------------------------------
    |
    | auto_close_after_days   A RESOLVED ticket with no activity (no comment, no
    |                         update) for this many days is closed automatically.
    | overdue_after_hours     An OPEN or IN-PROGRESS ticket with no activity for this
    |                         many hours is "overdue" and its owner gets a reminder.
    | remind_every_hours      Minimum time between two reminders for the same ticket.
    |
    */

    'auto_close_after_days' => (int) env('TICKETS_AUTO_CLOSE_AFTER_DAYS', 3),

    'overdue_after_hours' => (int) env('TICKETS_OVERDUE_AFTER_HOURS', 24),

    'remind_every_hours' => (int) env('TICKETS_REMIND_EVERY_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Links inside emails
    |--------------------------------------------------------------------------
    |
    | The "View ticket" button points to {frontend_url}/tickets/{id}.
    |
    */

    'frontend_url' => env('FRONTEND_URL', env('APP_URL', 'http://localhost')),

    /*
    |--------------------------------------------------------------------------
    | Notification queue
    |--------------------------------------------------------------------------
    |
    | Emails go to their own queue, so a flood of mail never delays other jobs.
    | The worker must listen to it: queue:work --queue=notifications,default
    |
    */

    'notifications_queue' => 'notifications',

];
