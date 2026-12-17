<?php

namespace App\Demo;

/** Word lists and text templates for the demo community. */
final class DemoContent
{
    /** country => [weight, timezones, first names, last names] */
    public const array COUNTRIES = [
        'US' => [16, ['America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles'], 'en'],
        'GB' => [9, ['Europe/London'], 'en'],
        'DE' => [9, ['Europe/Berlin'], 'de'],
        'RS' => [6, ['Europe/Belgrade'], 'sr'],
        'NL' => [5, ['Europe/Amsterdam'], 'nl'],
        'FR' => [5, ['Europe/Paris'], 'fr'],
        'ES' => [5, ['Europe/Madrid'], 'es'],
        'IT' => [4, ['Europe/Rome'], 'it'],
        'SE' => [4, ['Europe/Stockholm'], 'sv'],
        'CA' => [5, ['America/Toronto', 'America/Vancouver'], 'en'],
        'AU' => [4, ['Australia/Sydney', 'Australia/Melbourne'], 'en'],
        'PL' => [3, ['Europe/Warsaw'], 'pl'],
        'PT' => [2, ['Europe/Lisbon'], 'pt'],
        'IN' => [4, ['Asia/Kolkata'], 'en'],
        'BR' => [3, ['America/Sao_Paulo'], 'pt'],
        'HR' => [2, ['Europe/Zagreb'], 'hr'],
        'AT' => [2, ['Europe/Vienna'], 'de'],
        'CH' => [2, ['Europe/Zurich'], 'de'],
        'IE' => [2, ['Europe/Dublin'], 'en'],
        'DK' => [2, ['Europe/Copenhagen'], 'da'],
        'NO' => [1, ['Europe/Oslo'], 'nb'],
        'FI' => [1, ['Europe/Helsinki'], 'fi'],
        'MX' => [2, ['America/Mexico_City'], 'es'],
        'JP' => [1, ['Asia/Tokyo'], 'ja'],
        'NZ' => [1, ['Pacific/Auckland'], 'en'],
    ];

    public const array FIRST_NAMES = [
        'en' => ['Emma', 'Olivia', 'Ava', 'Mia', 'Sophie', 'Grace', 'Chloe', 'Lily', 'Hannah', 'Ella', 'Zoe', 'Ruby', 'Isla', 'Nora', 'Leah', 'Maya', 'Claire', 'Jess', 'Amelia', 'Harper',
            'Liam', 'Noah', 'Oliver', 'James', 'Ethan', 'Lucas', 'Henry', 'Jack', 'Owen', 'Sam', 'Ben', 'Daniel', 'Leo', 'Ryan', 'Nathan', 'Tom', 'Alex', 'Jordan', 'Chris', 'Matt',
            'Priya', 'Arjun', 'Ananya', 'Rohan', 'Kavya', 'Aisha', 'Omar', 'Tariq', 'Mei', 'Jin', 'Kai', 'Riley', 'Quinn', 'Casey', 'Skye', 'Willow', 'River', 'Aspen', 'Rowan', 'Sage'],
        'de' => ['Lena', 'Hannah', 'Leonie', 'Anna', 'Lea', 'Marie', 'Johanna', 'Clara', 'Paul', 'Jonas', 'Felix', 'Lukas', 'Maximilian', 'Finn', 'Niklas', 'Tim', 'Julia', 'Katharina', 'Moritz', 'Elias'],
        'sr' => ['Ana', 'Milica', 'Jovana', 'Marija', 'Teodora', 'Sara', 'Nina', 'Ivana', 'Jelena', 'Tamara', 'Marko', 'Stefan', 'Nikola', 'Luka', 'Lazar', 'Filip', 'Miloš', 'Nemanja', 'Vuk', 'Dušan'],
        'hr' => ['Petra', 'Lucija', 'Mia', 'Ema', 'Iva', 'Ivan', 'Josip', 'Matej', 'Ante', 'Karlo'],
        'nl' => ['Sanne', 'Fleur', 'Lotte', 'Eva', 'Femke', 'Daan', 'Sem', 'Bram', 'Thijs', 'Jesse', 'Ruben', 'Noor'],
        'fr' => ['Camille', 'Léa', 'Manon', 'Chloé', 'Inès', 'Louise', 'Hugo', 'Louis', 'Gabriel', 'Arthur', 'Théo', 'Jules', 'Margaux', 'Lucie'],
        'es' => ['Lucía', 'Sofía', 'Martina', 'Paula', 'Valeria', 'Carmen', 'Alejandro', 'Pablo', 'Diego', 'Javier', 'Mateo', 'Hugo', 'Daniela', 'Andrés', 'Ximena', 'Santiago'],
        'it' => ['Giulia', 'Chiara', 'Francesca', 'Sara', 'Alice', 'Marco', 'Luca', 'Matteo', 'Lorenzo', 'Andrea', 'Davide', 'Elena'],
        'sv' => ['Elsa', 'Alva', 'Ebba', 'Maja', 'Astrid', 'Oscar', 'Erik', 'Axel', 'Nils', 'Hugo'],
        'pl' => ['Zuzanna', 'Julia', 'Maja', 'Zofia', 'Kacper', 'Jakub', 'Szymon', 'Antoni', 'Ola', 'Kasia'],
        'pt' => ['Beatriz', 'Mariana', 'Inês', 'Ana', 'João', 'Tiago', 'Pedro', 'Rafael', 'Larissa', 'Gabriela', 'Thiago', 'Bruna'],
        'da' => ['Freja', 'Ida', 'Clara', 'Magnus', 'Mads', 'Emil', 'Signe'],
        'nb' => ['Ingrid', 'Nora', 'Sindre', 'Henrik', 'Sigrid'],
        'fi' => ['Aino', 'Eveliina', 'Veeti', 'Onni', 'Siiri'],
        'ja' => ['Yui', 'Haruka', 'Sakura', 'Ren', 'Haruto', 'Sota', 'Aoi'],
    ];

    public const array LAST_NAMES = [
        'en' => ['Smith', 'Johnson', 'Brown', 'Taylor', 'Wilson', 'Clarke', 'Walker', 'Hughes', 'Green', 'Wood', 'Hall', 'Wright', 'Turner', 'Murphy', 'Kelly', 'Patel', 'Shah', 'Nguyen', 'Kim', 'Chen', 'Rivers', 'Fields', 'Moore', 'Bennett', 'Reid'],
        'de' => ['Müller', 'Schmidt', 'Schneider', 'Fischer', 'Weber', 'Wagner', 'Becker', 'Hoffmann', 'Koch', 'Richter', 'Wolf', 'Neumann'],
        'sr' => ['Petrović', 'Jovanović', 'Nikolić', 'Marković', 'Đorđević', 'Stojanović', 'Ilić', 'Pavlović', 'Simić', 'Kostić', 'Lukić', 'Popović'],
        'hr' => ['Horvat', 'Kovačević', 'Babić', 'Marić', 'Jurić', 'Novak'],
        'nl' => ['de Jong', 'Jansen', 'de Vries', 'Bakker', 'Visser', 'Smit', 'Meijer', 'Mulder'],
        'fr' => ['Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Petit', 'Durand', 'Leroy', 'Moreau', 'Laurent'],
        'es' => ['García', 'Martínez', 'López', 'Sánchez', 'Pérez', 'Gómez', 'Ruiz', 'Hernández', 'Díaz', 'Moreno', 'Torres', 'Ramírez'],
        'it' => ['Rossi', 'Russo', 'Ferrari', 'Esposito', 'Bianchi', 'Romano', 'Colombo', 'Ricci'],
        'sv' => ['Andersson', 'Johansson', 'Karlsson', 'Nilsson', 'Eriksson', 'Lindqvist'],
        'pl' => ['Nowak', 'Kowalski', 'Wiśniewska', 'Wójcik', 'Kamiński', 'Lewandowska'],
        'pt' => ['Silva', 'Santos', 'Ferreira', 'Pereira', 'Oliveira', 'Costa', 'Rodrigues', 'Almeida'],
        'da' => ['Nielsen', 'Jensen', 'Hansen', 'Pedersen'],
        'nb' => ['Hansen', 'Olsen', 'Berg', 'Haugen'],
        'fi' => ['Korhonen', 'Virtanen', 'Mäkinen', 'Nieminen'],
        'ja' => ['Sato', 'Suzuki', 'Takahashi', 'Tanaka', 'Watanabe'],
    ];

    public const array HANDLE_WORDS = ['green', 'leafy', 'eco', 'wild', 'sunny', 'mossy', 'river', 'forest', 'fern', 'pine', 'bloom', 'bike', 'compost', 'zero', 'seed', 'earth', 'birch', 'clover', 'tide', 'meadow'];

    public const array BIOS = [
        'Trying to waste less, one small habit at a time.',
        'Bike commuter, compost nerd, part-time plant parent.',
        'Learning to live lighter. Mostly failing at the shower timer.',
        'Two kids, one dog, way too many reusable bags.',
        'Teacher. Started this with my class and kept going.',
        'Plant-based most days. Coffee every day.',
        'Recovering fast-fashion addict. 6 months no new clothes!',
        'Engineer who got curious about my own energy bill.',
        'Here for the streaks, staying for the community.',
        'Balcony gardener and rainwater collector.',
        'Slowly turning my flat into a zero-waste flat.',
        'Climate anxiety → climate action.',
        'Repair café volunteer. Bring me your broken toaster.',
        'Weekend hiker, weekday public transport fan.',
        'Small changes, big streaks.',
        'My partner says I talk about compost too much. They are right.',
        'Student on a budget: turns out green living saves money.',
        'Retired and finally have time to do this properly.',
        'Nurse on night shifts, still keeping my habits going.',
        'Cooking more, wasting less, eating better.',
        'Secondhand everything. Ask me about thrift finds.',
        'Dad of three. We made it a family challenge.',
        'Designer. Trying to make sustainable look easy.',
        'Started on day one, still here.',
        'Mostly here for the badges, honestly.',
        'Learning, sharing, improving.',
        'Every bottle refused counts.',
        'Turning off lights since 1998 (my dad would be proud).',
    ];

    public const array LIFESTYLES = [
        ['housing' => 'apartment', 'transport' => 'transit', 'diet' => 'omnivore'],
        ['housing' => 'house', 'transport' => 'car', 'diet' => 'flexitarian'],
        ['housing' => 'apartment', 'transport' => 'bike', 'diet' => 'vegetarian'],
        ['housing' => 'shared', 'transport' => 'walk', 'diet' => 'vegan'],
        ['housing' => 'house', 'transport' => 'mixed', 'diet' => 'omnivore'],
    ];

    /** Progress post bodies per category. "{title}" is the challenge title. */
    public const array POSTS = [
        'waste' => [
            'Finally got the whole flat sorting properly. Paper, plastic, glass, all labelled.',
            'Bins are so much emptier this week. Did not expect it to be this visible.',
            'Took a whole bag of batteries to the collection point. Where do they all come from?',
            'Refused three plastic bags today. The cashier looked impressed. Or confused.',
            'Compost is alive! Steaming on a cold morning, which apparently is a good sign.',
            'My kids now correct ME when I put something in the wrong bin.',
            'Trash audit done. Number one culprit: snack wrappers. Working on it.',
            'Brought my own containers to the bulk store. Less awkward than I feared.',
            'Reusable bottle went everywhere with me this week.',
            '{title} done ✅',
            'Small one, but {title} is checked off.',
            'Half the bin! Four weeks in a row. Very proud of this one.',
        ],
        'water' => [
            'Five-minute shower with a playlist timer. Two songs and out.',
            'Fixed the dripping tap that has been annoying me for a year. 10 minutes with a YouTube video.',
            'Tap off while brushing. Such a tiny thing, but it adds up.',
            'Rain barrel is set up and already half full after last night.',
            'Only ran the dishwasher when completely full all week.',
            'Read the water meter at the start and end of the week. Eye-opening.',
            'Watering the tomatoes at dusk now. They seem happier too.',
            'Leak hunt done. Found a running toilet, fixed with a new flapper.',
            '{title}: done!',
            'Another day, another quick shower. Streak is growing.',
            'Installed an aerator. Same pressure feel, way less water.',
        ],
        'energy' => [
            'Unplugged everything on standby before bed. The router can stay.',
            'Swapped the last old bulbs for LEDs. The hallway is brighter now too.',
            'Lights out in every empty room today. The family is learning.',
            'Turned the heating down one degree and put on a sweater. Did not notice after an hour.',
            'Washing at 30°C now. Clothes come out just as clean.',
            'Standby-free week done. Power strip with a switch was the trick.',
            'Air-dried all the laundry this week instead of the dryer.',
            '{title} ✔️',
            'Checked our energy bill against last year. Down 12%!',
            'Sealed the drafty window with some tape. Room feels warmer already.',
        ],
        'food' => [
            'Meal planned the whole week. Shopping took half the time.',
            'Zero food thrown out this week. Leftover soup saved the day.',
            'Tried a lentil bolognese. Nobody at the table noticed the difference.',
            'Farmers market haul! All local, all in my own bags.',
            'Two plant-based days this week. Chickpea curry is the new family favourite.',
            'Froze the overripe bananas. Smoothie season.',
            'First time cooking with seasonal veg only. Pumpkin everything.',
            '{title} done. Easier than I thought.',
            'Packed lunch every day this week. Saved money too.',
            'Made stock from veggie scraps. Free soup base!',
        ],
        'mobility' => [
            'Biked to work all week. Legs hate me, head loves me.',
            'Took the train instead of a short flight. Read a whole book on the way.',
            'Walked every trip under 2 km today.',
            'Car stayed parked all weekend. We discovered a park ten minutes from home.',
            'Bus + walk combo to the office. Only 8 minutes slower than driving.',
            'Carpooled with two colleagues. Nicer than driving alone too.',
            'Checked tyre pressure on the car. Small thing, better mileage.',
            '{title} complete 🚲',
            'First month with a transit pass instead of driving daily.',
        ],
        'consumption' => [
            'Thirty days without buying anything new I did not need. Wishlist shrank by itself.',
            'Found a great winter coat secondhand. Like new.',
            'Repaired my headphones with a 2 euro part instead of buying new ones.',
            'Borrowed a drill from a neighbour instead of buying one. Met a nice person too.',
            'Unsubscribed from all the shop newsletters. Fewer temptations.',
            'Sold old clothes online. Someone else gets to love them now.',
            'Took a broken lamp to the repair café. Works again!',
            '{title} done.',
            'Waited 30 days on that impulse buy. Did not need it after all.',
        ],
    ];

    public const array FREE_POSTS = [
        'Week {n} on EcoQuest. Never thought I would care this much about a streak.',
        'Anyone else get unreasonably happy when the recycling bin is fuller than the trash bin?',
        'Small reminder: you do not have to be perfect. Just better than last week.',
        'Our office started a sorting station after I kept bringing it up. Persistence pays off.',
        'The best part of this app is seeing what everyone else is doing. Keep going, people!',
        'Rainy Sunday, cooked a big batch of soup with everything left in the fridge.',
        'Showed my parents this app. My dad is now competing with me on energy quests.',
        'Took a walk to the river today. Remembered why I am doing all this.',
        'Today I learned that greasy pizza boxes do not go into paper recycling in my town.',
        'Just hit a new level! The new frame looks great.',
        'Started a little seed library at work. Already 20 packets swapped.',
        'Community clean-up this morning: 14 bags of litter from one small park.',
        'Thinking about getting a cargo bike. Anyone have experience?',
        'Not much progress this week, life got busy. Back at it tomorrow.',
        'Three months in. My habits feel automatic now.',
    ];

    public const array COMMENTS = [
        'Love this! 🌱', 'Great job!', 'This is inspiring, going to try it this week.', 'Nice streak!', 'Well done 👏',
        'How long did that take you?', 'Same here, it gets easier after the first week.', 'Where did you get it?',
        'This is the way.', 'So good to see this.', 'Respect! I struggle with that one.', 'Adding this to my quests now.',
        'Ha, my kids do the same thing.', 'That is a lot of batteries!', 'Looks great!', 'Keep it up!',
        'Thanks for sharing, I needed the motivation today.', 'What recipe did you use?', 'Brilliant idea.',
        'We did this last month, totally worth it.', 'Proud of you!', 'Nice one 💚', 'This made my day.',
        'Can confirm, the playlist trick works.', 'Did you notice a difference on the bill?', 'Goals.',
        'Our town has the same rules, so confusing at first.', 'Amazing progress!', 'Tip: a timer on the fridge helps a lot.',
        'Saving this for later.', 'You are on fire this week 🔥', 'Welcome to the club!',
    ];

    public const array REPLIES = [
        'Thanks! It took a couple of weeks to stick.', 'Thank you! 😊', 'Just a local shop, nothing special.',
        'About an hour, most of it reading the instructions.', 'Highly recommend it!', 'Haha yes, they are relentless.',
        'Thanks, you too!', 'Let me know how it goes!',
    ];

    /** Discussion topics per category: [kind, title, body]. */
    public const array TOPICS = [
        'waste' => [
            ['QUESTION', 'Do you rinse yogurt cups before recycling?', 'I always wonder if the water used to rinse cancels out the benefit. How do you handle it?'],
            ['GUIDE', 'Starting a balcony compost: what worked for me', 'Small bokashi bucket, bran, and patience. Drain the liquid every few days and dilute it as plant food. No smell if you keep the lid closed.'],
            ['EXPERIENCE', 'One month of zero-waste shopping', 'Harder than expected for snacks and cleaning products, easy for everything else. Bulk store prices were similar to the supermarket.'],
            ['LOCAL', 'Battery drop-off points in Belgrade?', 'Looking for places that actually take small batteries. The supermarket bins are always full.'],
            ['QUESTION', 'Best reusable alternative to cling film?', 'Beeswax wraps, silicone lids or just plates on top of bowls?'],
        ],
        'water' => [
            ['QUESTION', 'Does a low-flow showerhead feel weak?', 'Thinking of installing one but worried about pressure. Experiences?'],
            ['GUIDE', 'How to find a hidden toilet leak', 'Put a few drops of food colouring in the tank and wait 15 minutes without flushing. Colour in the bowl means a leak.'],
            ['EXPERIENCE', 'Our rain barrel saved a lot this summer', 'Garden watered almost entirely with rainwater from June to August. Mosquito net on top is a must.'],
            ['QUESTION', 'Is the dishwasher really better than hand washing?', 'Read conflicting things. Full loads in eco mode vs a basin of water?'],
        ],
        'energy' => [
            ['QUESTION', 'Which devices use the most on standby?', 'My TV box seems to be always warm. What else should I unplug?'],
            ['GUIDE', 'Cheap draught-proofing that actually works', 'Foam tape on window frames, a draught snake for the door, and closing curtains at dusk. Under 20 euros total.'],
            ['EXPERIENCE', 'Heat pump after one winter', 'Bills went down about 40% compared to the old gas boiler. Takes some tuning of the flow temperature.'],
            ['QUESTION', 'Is it worth getting a smart plug to track usage?', 'Curious whether people actually changed habits after measuring.'],
            ['LOCAL', 'Solar panel installers in Amsterdam?', 'Anyone had a good experience with a local installer for an apartment roof?'],
        ],
        'food' => [
            ['QUESTION', 'Easy plant-based dinners for picky kids?', 'Mine refuse anything with visible beans. Ideas welcome!'],
            ['GUIDE', 'My weekly meal-planning routine', 'Sunday: check the fridge, plan 4 dinners around what needs using, leave 2 nights for leftovers. Shopping list from the plan only.'],
            ['EXPERIENCE', 'Tried a month of seasonal-only vegetables', 'Lots of cabbage and root veg in winter, but I discovered celeriac. Big fan now.'],
            ['QUESTION', 'How do you store herbs so they last?', 'Mine always wilt in two days.'],
        ],
        'mobility' => [
            ['QUESTION', 'Winter cycling tips?', 'First winter commuting by bike. What gear actually matters?'],
            ['EXPERIENCE', 'Sold our second car, six months later', 'Thought it would be hard. Mostly it was not. Car sharing for the rare big trips.'],
            ['GUIDE', 'Planning a train holiday across Europe', 'Night trains are back! Book early, use a rail pass if you have more than 3 legs.'],
            ['LOCAL', 'Safe bike routes into central London?', 'Looking for something that avoids the worst roundabouts.'],
        ],
        'consumption' => [
            ['QUESTION', 'Where do you buy secondhand electronics safely?', 'Refurbished phones: worth it?'],
            ['GUIDE', 'The 30-day rule for impulse buys', 'Add it to a list with the date. If you still want it in 30 days, think again. Most items disappear from the list on their own.'],
            ['EXPERIENCE', 'Visited my first repair café', 'Got a kettle and a jacket zip fixed. Volunteers were amazing.'],
            ['QUESTION', 'Capsule wardrobe: how many items do you have?', 'Trying to cut down and wondering what is realistic.'],
        ],
    ];

    public const array TOPIC_REPLIES = [
        'Great question, following this.', 'We tried this, it worked well for us.', 'Thanks for writing this up!',
        'In my experience it depends a lot on where you live.', 'I had the same doubt, ended up just trying it.',
        'Our local council has a guide on exactly this.', 'Honestly the easiest change I made all year.',
        'Saving this thread.', 'Second this, very useful.', 'Could you share more details?',
        'Took me a while to get used to it, but worth it.', 'Good tip, thank you!', 'Same experience here.',
        'I would add: start small and build up.', 'Interesting, never thought about it that way.',
    ];
}
