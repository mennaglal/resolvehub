<?php

return [
    'greeting' => 'Hello :name,',
    'salutation' => 'Regards, the ResolveHub support team',
    'view_ticket' => 'View ticket',
    'ticket_line' => 'Ticket #:id: :subject',
    'status_line' => 'Status: :status | Priority: :priority',
    'the_system' => 'the system',

    'statuses' => [
        'open' => 'Open',
        'in_progress' => 'In progress',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],

    'priorities' => [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'urgent' => 'Urgent',
    ],

    'created' => [
        'customer' => [
            'subject' => 'We received your ticket #:id',
            'intro' => 'Thank you for contacting us. Your ticket was created and our team will get back to you soon.',
        ],
        'staff' => [
            'subject' => 'New ticket #:id: :subject',
            'intro' => ':customer opened a new ticket (:priority priority) in the category :category.',
        ],
    ],

    'assigned' => [
        'agent' => [
            'subject' => 'Ticket #:id was assigned to you',
            'intro' => ':by assigned this ticket to you.',
        ],
        'customer' => [
            'subject' => 'An agent is now handling your ticket #:id',
            'intro' => ':agent is now handling your ticket.',
        ],
    ],

    'reply' => [
        'customer' => [
            'subject' => 'New reply on your ticket #:id',
            'intro' => ':author replied to your ticket:',
        ],
        'staff' => [
            'subject' => 'New reply on ticket #:id',
            'intro' => ':author replied on this ticket:',
        ],
    ],

    'status' => [
        'subject' => 'Ticket #:id is now :status',
        'intro' => 'The status of ticket #:id changed from :from to :to.',
        'auto_closed' => 'We closed this ticket automatically because there was no activity for :days days. If you still need help, please open a new ticket.',
    ],

    'reminder' => [
        'agent' => [
            'subject' => 'Reminder: ticket #:id needs your attention',
            'intro' => 'This ticket is yours and has had no activity for more than :hours hours.',
        ],
        'queue' => [
            'subject' => 'Reminder: ticket #:id is still waiting for an agent',
            'intro' => 'Nobody has taken this ticket and it has had no activity for more than :hours hours.',
        ],
    ],
];
