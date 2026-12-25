<?php

return [
    'greeting' => 'مرحبًا :name،',
    'salutation' => 'مع تحيات فريق دعم ResolveHub',
    'view_ticket' => 'عرض التذكرة',
    'ticket_line' => 'التذكرة رقم :id: :subject',
    'status_line' => 'الحالة: :status | الأولوية: :priority',
    'the_system' => 'النظام',

    'statuses' => [
        'open' => 'مفتوحة',
        'in_progress' => 'قيد المعالجة',
        'resolved' => 'تم حلها',
        'closed' => 'مغلقة',
    ],

    'priorities' => [
        'low' => 'منخفضة',
        'medium' => 'متوسطة',
        'high' => 'عالية',
        'urgent' => 'عاجلة',
    ],

    'created' => [
        'customer' => [
            'subject' => 'استلمنا تذكرتك رقم :id',
            'intro' => 'شكرًا لتواصلك معنا. تم إنشاء تذكرتك وسيرد عليك فريقنا في أقرب وقت.',
        ],
        'staff' => [
            'subject' => 'تذكرة جديدة رقم :id: :subject',
            'intro' => 'فتح :customer تذكرة جديدة (الأولوية: :priority) في التصنيف :category.',
        ],
    ],

    'assigned' => [
        'agent' => [
            'subject' => 'تم تعيين التذكرة رقم :id لك',
            'intro' => 'قام :by بتعيين هذه التذكرة لك.',
        ],
        'customer' => [
            'subject' => 'موظف دعم يتولى الآن تذكرتك رقم :id',
            'intro' => ':agent يتولى الآن معالجة تذكرتك.',
        ],
    ],

    'reply' => [
        'customer' => [
            'subject' => 'رد جديد على تذكرتك رقم :id',
            'intro' => 'رد :author على تذكرتك:',
        ],
        'staff' => [
            'subject' => 'رد جديد على التذكرة رقم :id',
            'intro' => 'رد :author على هذه التذكرة:',
        ],
    ],

    'status' => [
        'subject' => 'التذكرة رقم :id أصبحت :status',
        'intro' => 'تغيّرت حالة التذكرة رقم :id من :from إلى :to.',
        'auto_closed' => 'أغلقنا هذه التذكرة تلقائيًا لعدم وجود أي نشاط عليها لمدة :days أيام. إذا كنت ما زلت بحاجة إلى مساعدة، يرجى فتح تذكرة جديدة.',
    ],

    'reminder' => [
        'agent' => [
            'subject' => 'تذكير: التذكرة رقم :id تحتاج إلى اهتمامك',
            'intro' => 'هذه التذكرة مسندة إليك ولم يحدث عليها أي نشاط منذ أكثر من :hours ساعة.',
        ],
        'queue' => [
            'subject' => 'تذكير: التذكرة رقم :id ما زالت تنتظر موظف دعم',
            'intro' => 'لم يتول أحد هذه التذكرة ولم يحدث عليها أي نشاط منذ أكثر من :hours ساعة.',
        ],
    ],
];
