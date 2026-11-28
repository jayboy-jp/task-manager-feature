<?php

declare(strict_types=1);

namespace App\Database\Seed;

use App\Domain\Role;
use App\Domain\TaskCategory as C;
use App\Domain\TaskPriority as P;
use App\Domain\TaskStatus as S;

/**
 * The demo data as a plain table (docs/architecture.md section 9.1), so it can be read and reviewed at a glance.
 * Dates are offsets from the day the seed runs, which keeps the overdue / today / this week views populated
 * whenever the project is started. On a fresh database the users get ids 1 to 5 in this order.
 */
final class DemoData
{
    /** @return list<DemoUser> */
    public static function users(): array
    {
        return [
            new DemoUser('Admin User', 'admin@example.com', 'Admin@12345', Role::Admin, true, 1),
            new DemoUser('Demo User', 'user@example.com', 'User@12345', Role::User, true, 2),
            new DemoUser('Jane Doe', 'jane@example.com', 'Jane@12345', Role::User, true, 3),
            new DemoUser('Sam Patel', 'sam@example.com', 'Sam@123456', Role::User, true, null),
            // Deactivated: shows the "account disabled" state of the sign-in screen and the admin list.
            new DemoUser('Taylor Quinn', 'taylor@example.com', 'Taylor@12345', Role::User, false, 12),
        ];
    }

    /** @return list<DemoTask> */
    public static function tasks(): array
    {
        return [
            // Admin User
            new DemoTask(1, 'Review Q4 infrastructure budget', S::InProgress, P::High, C::Finance, due: 3, created: 6),
            new DemoTask(
                1,
                'Rotate production API keys',
                S::Todo,
                P::Urgent,
                C::Work,
                due: -2,
                created: 12,
                description: 'Keys older than 90 days: payments, mail, storage.',
            ),
            new DemoTask(1, 'Draft onboarding guide for new hires', S::Todo, P::Medium, C::Work, due: 12, created: 4),
            new DemoTask(1, 'Approve pending access requests', S::Done, P::Medium, C::Work, due: -4, created: 9, done: 5),
            new DemoTask(1, 'Book offsite venue', S::Todo, P::Low, C::Work, due: null, created: 15),
            new DemoTask(1, 'Schedule quarterly security audit', S::InProgress, P::High, C::Work, due: 6, created: 8),
            // Demo User
            new DemoTask(2, 'Finish React course module 5', S::InProgress, P::Medium, C::Study, due: 4, created: 7),
            new DemoTask(
                2,
                'Pay electricity bill',
                S::Todo,
                P::Urgent,
                C::Finance,
                due: 0,
                created: 3,
                description: 'Due at the end of the day, pay from the savings account.',
            ),
            new DemoTask(
                2,
                'Buy groceries for the week',
                S::Todo,
                P::Medium,
                C::Home,
                due: 1,
                created: 1,
                description: "Milk, eggs, rice, spinach, coffee.\nCheck the pantry first.",
            ),
            new DemoTask(2, 'Book dentist appointment', S::Todo, P::Low, C::Health, due: 10, created: 10),
            new DemoTask(2, 'Renew car insurance', S::Todo, P::High, C::Finance, due: -3, created: 20),
            new DemoTask(2, 'Go for a 5 km run', S::Done, P::Low, C::Health, due: null, created: 6, done: 1),
            new DemoTask(2, 'Reply to landlord about lease renewal', S::Done, P::High, C::Personal, due: -1, created: 9, done: 2),
            new DemoTask(2, 'Clean the garage', S::Todo, P::Low, C::Home, due: null, created: 25),
            new DemoTask(2, 'Prepare slides for team demo', S::InProgress, P::High, C::Work, due: 2, created: 5),
            new DemoTask(2, 'Submit expense report', S::Done, P::Medium, C::Work, due: -5, created: 8, done: 3),
            new DemoTask(2, 'Read chapter 3 of Designing Data-Intensive Applications', S::InProgress, P::Low, C::Study, due: 14, created: 11),
            new DemoTask(2, 'Call mom', S::Done, P::Medium, C::Personal, due: 0, created: 2, done: 0),
            new DemoTask(2, 'Fix leaking kitchen tap', S::Todo, P::Medium, C::Home, due: -1, created: 4),
            // Jane Doe
            new DemoTask(3, 'Prepare Q4 board deck', S::InProgress, P::High, C::Work, due: 5, created: 7),
            new DemoTask(3, 'Renew passport', S::Todo, P::Medium, C::Personal, due: null, created: 13),
            new DemoTask(3, 'Plan weekend trip to Lonavala', S::Todo, P::Low, C::Personal, due: 9, created: 5),
            new DemoTask(3, 'Finish thesis literature review', S::InProgress, P::Urgent, C::Study, due: 2, created: 14),
            new DemoTask(3, 'Register for yoga class', S::Done, P::Low, C::Health, due: null, created: 10, done: 4),
            new DemoTask(3, 'File income tax return', S::Todo, P::Urgent, C::Finance, due: -6, created: 18),
            new DemoTask(3, 'Write unit tests for the payment module', S::InProgress, P::High, C::Work, due: 1, created: 6),
            new DemoTask(3, 'Organise the bookshelf', S::Todo, P::Low, C::Home, due: null, created: 21),
            new DemoTask(3, 'Send birthday gift to Anita', S::Done, P::Medium, C::Personal, due: -7, created: 12, done: 6),
            new DemoTask(3, 'Review pull request 482', S::Done, P::Medium, C::Work, due: 0, created: 3, done: 1),
            new DemoTask(3, 'Update LinkedIn profile', S::Todo, P::Low, C::Other, due: 20, created: 9),
            // Sam Patel
            new DemoTask(4, 'Set up CI pipeline for the mobile app', S::InProgress, P::High, C::Work, due: 7, created: 6),
            new DemoTask(4, 'Order a replacement laptop charger', S::Todo, P::Medium, C::Other, due: 0, created: 2),
            new DemoTask(4, 'Water the plants', S::Done, P::Low, C::Home, due: null, created: 4, done: 0),
            new DemoTask(4, 'Practice for the system design interview', S::Todo, P::High, C::Study, due: 11, created: 8),
            new DemoTask(4, 'Pay credit card bill', S::Done, P::High, C::Finance, due: -2, created: 7, done: 2),
            // Taylor Quinn (deactivated)
            new DemoTask(5, 'Hand over project documentation', S::Done, P::Medium, C::Work, due: -10, created: 20, done: 13),
            new DemoTask(5, 'Return office equipment', S::Todo, P::Low, C::Other, due: -9, created: 22),
        ];
    }
}
