CREATE OR REPLACE VIEW `view_rechnungsausgang_buchhaltung_classic_line_dif` AS 

with sc as (
    select
        `blg_pos_rechnung`.`beleg` AS `beleg`,
        sum(
            if(
                `blg_pos_rechnung`.`steuersatz` = 0,
                `blg_pos_rechnung`.`netto`,
                0
            )
        ) AS `netto_0`,
        0 AS `steuer_0`,
        sum(
            if(
                `blg_pos_rechnung`.`steuersatz` = 19,
                `blg_pos_rechnung`.`netto`,
                0
            )
        ) AS `netto_19`,
        sum(
            if(
                `blg_pos_rechnung`.`steuersatz` = 19,
                `blg_pos_rechnung`.`steuer`,
                0
            )
        ) AS `steuer_19`
    from
        `blg_pos_rechnung`
    group by
        `blg_pos_rechnung`.`beleg`
),
rad as (
    select
        'RAD40' AS `01`,
        '0' AS `02`, // 0 rechnung, 1 stornorechnung, 2 gutschrift
        `j`.`job_number` AS `03`,
        concat('', `h`.`id`) AS `04`,
        date_format(`h`.`datum`, '%d%m%y') AS `05`,
        concat('', `h`.`id`) AS `06`,
        ' ' AS `07`,
        concat('', lpad(`adr`.`kundenkonto`, 5, '0'), '00000') AS `08`,
        '01' AS `09`,
        '1' AS `10`,
        '00' AS `11`,
        '0' AS `12`,
        concat(
            lpad(
                coalesce(
                    to_days(`h`.`discountdate`) - to_days(`h`.`datum`),
                    0
                ),
                3,
                '0'
            ),
            lpad(round(coalesce(`h`.`discount`, 0) * 100, 0), 4, '0'),
            '0000000',
            lpad(
                coalesce(
                    to_days(`h`.`faelligam`) - to_days(`h`.`datum`),
                    0
                ),
                3,
                '0'
            )
        ) AS `13`,
        'EUR' AS `14`,
        '0' AS `15`,
        '6' AS `16`,
        date_format(`h`.`faelligam`, '%d%m%y') AS `17`,
        ' ' AS `18`,
        '0.00' AS `19`,
        '0000000000' AS `20`,
        '1.00' AS `21`,
        cast(
            cast(
                round(coalesce(`h`.`brutto`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `22`,
        cast(
            cast(
                round(coalesce(`h`.`netto`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `23`,
        cast(
            cast(
                round(coalesce(`h`.`brutto`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `24`,
        cast(
            cast(
                round(coalesce(`h`.`netto`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `25`,
        '001' AS `26`,
        '0' AS `27`,
        '0' AS `28`,
        '0' AS `29`,
        '0' AS `30`,
        '' AS `31`,
        cast(
            cast(
                round(coalesce(`sc`.`netto_0`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `32`,
        cast(
            cast(
                round(coalesce(`sc`.`steuer_0`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `33`,
        cast(
            cast(
                round(coalesce(`sc`.`netto_0`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `34`,
        cast(
            cast(
                round(coalesce(`sc`.`steuer_0`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `35`,
        '009' AS `36`,
        cast(
            cast(
                round(coalesce(`sc`.`netto_19`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `37`,
        cast(
            cast(
                round(coalesce(`sc`.`steuer_19`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `38`,
        cast(
            cast(
                round(coalesce(`sc`.`netto_19`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `39`,
        cast(
            cast(
                round(coalesce(`sc`.`steuer_19`, 0), 2) as decimal(11, 2)
            ) as char charset utf8mb4
        ) AS `40`,
        '0' AS `41`,
        '0' AS `42`,
        '0' AS `43`,
        '0' AS `44`,
        '0' AS `45`,
        '0' AS `46`,
        '0' AS `47`,
        '0' AS `48`,
        '0' AS `49`,
        '0' AS `50`,
        '0' AS `51`,
        '0' AS `52`,
        '0' AS `53`,
        '0' AS `54`,
        '0' AS `55`,
        '0' AS `56`,
        '0' AS `57`,
        '0' AS `58`,
        '0' AS `59`,
        '0' AS `60`,
        '0' AS `61`,
        '0' AS `62`,
        '0' AS `63`,
        '0' AS `64`,
        '0' AS `65`,
        '0' AS `66`,
        '0' AS `67`,
        '0' AS `68`,
        '0' AS `69`,
        '0' AS `70`,
        concat(rpad(`h`.`id`, 15, '0')) AS `row_id`,
        substr(`h`.`buchungsdatum`, 1, 7) AS `helperperiod`
    from
        (
            (
                (
                    (
                        `blg_hdr_rechnung` `h`
                        join `blg_adressen_rechnung` `a` on(`a`.`id` = `h`.`id`)
                    )
                    join `sc` on(`sc`.`beleg` = `h`.`id`)
                )
                join `adressen` `adr` on(
                    (`a`.`kundennummer`, `a`.`kostenstelle`) = (`adr`.`kundennummer`, `adr`.`kostenstelle`)
                )
            )
            left join `tualo_job` `j` on(`h`.`jobid` = `j`.`id`)
        )
    where
        `h`.`datum` >= '2026-11-23'
        and `h`.`id` > 262612
),
rae as (
    select
        'RAE40' AS `01`,
        `p`.`konto` AS `02`,
        ' ' AS `03`,
        '01' AS `04`,
        '001' AS `05`,
        '0' AS `06`,
        '0' AS `07`,
        if(`p`.`steuersatz` = 0, '', '0') AS `08`,
        if(
            `p`.`steuersatz` = 0,
            cast(
                cast(
                    round(coalesce(`p`.`netto`, 0), 2) as decimal(11, 2)
                ) as char charset utf8mb4
            ),
            '0'
        ) AS `09`,
        if(
            `p`.`steuersatz` = 0,
            cast(
                cast(
                    round(coalesce(`p`.`netto`, 0), 2) as decimal(11, 2)
                ) as char charset utf8mb4
            ),
            '0'
        ) AS `10`,
        '009' AS `11`,
        if(
            `p`.`steuersatz` = 19,
            cast(
                cast(
                    round(coalesce(`p`.`netto`, 0), 2) as decimal(11, 2)
                ) as char charset utf8mb4
            ),
            '0'
        ) AS `12`,
        if(
            `p`.`steuersatz` = 19,
            cast(
                cast(
                    round(coalesce(`p`.`netto`, 0), 2) as decimal(11, 2)
                ) as char charset utf8mb4
            ),
            '0'
        ) AS `13`,
        '0' AS `14`,
        '0' AS `15`,
        '0' AS `16`,
        '0' AS `17`,
        '0' AS `18`,
        '0' AS `19`,
        '0' AS `20`,
        '0' AS `21`,
        '0' AS `22`,
        '0' AS `23`,
        '0' AS `24`,
        '0' AS `25`,
        '0' AS `26`,
        '0' AS `27`,
        '0' AS `28`,
        '0' AS `29`,
        '0' AS `30`,
        '0' AS `31`,
        NULL AS `32`,
        NULL AS `33`,
        NULL AS `34`,
        NULL AS `35`,
        NULL AS `36`,
        NULL AS `37`,
        NULL AS `38`,
        NULL AS `39`,
        NULL AS `40`,
        NULL AS `41`,
        NULL AS `42`,
        NULL AS `43`,
        NULL AS `44`,
        NULL AS `45`,
        NULL AS `46`,
        NULL AS `47`,
        NULL AS `48`,
        NULL AS `49`,
        NULL AS `50`,
        NULL AS `51`,
        NULL AS `52`,
        NULL AS `53`,
        NULL AS `54`,
        NULL AS `55`,
        NULL AS `56`,
        NULL AS `57`,
        NULL AS `58`,
        NULL AS `59`,
        NULL AS `60`,
        NULL AS `61`,
        NULL AS `62`,
        NULL AS `63`,
        NULL AS `64`,
        NULL AS `65`,
        NULL AS `66`,
        NULL AS `67`,
        NULL AS `68`,
        NULL AS `69`,
        NULL AS `70`,
        concat(rpad(`p`.`beleg`, 6, '0'), lpad(`p`.`id`, 9, '0')) AS `row_id`,
        substr(`h`.`buchungsdatum`, 1, 7) AS `helperperiod`
    from
        (
            `blg_pos_rechnung` `p`
            join `blg_hdr_rechnung` `h` on(`p`.`beleg` = `h`.`id`)
        )
    where
        `h`.`datum` >= '2026-11-23'
        and `h`.`id` > 262612
)
select
    `rad`.`01` AS `01`,
    `rad`.`02` AS `02`,
    `rad`.`03` AS `03`,
    `rad`.`04` AS `04`,
    `rad`.`05` AS `05`,
    `rad`.`06` AS `06`,
    `rad`.`07` AS `07`,
    `rad`.`08` AS `08`,
    `rad`.`09` AS `09`,
    `rad`.`10` AS `10`,
    `rad`.`11` AS `11`,
    `rad`.`12` AS `12`,
    `rad`.`13` AS `13`,
    `rad`.`14` AS `14`,
    `rad`.`15` AS `15`,
    `rad`.`16` AS `16`,
    `rad`.`17` AS `17`,
    `rad`.`18` AS `18`,
    `rad`.`19` AS `19`,
    `rad`.`20` AS `20`,
    `rad`.`21` AS `21`,
    `rad`.`22` AS `22`,
    `rad`.`23` AS `23`,
    `rad`.`24` AS `24`,
    `rad`.`25` AS `25`,
    `rad`.`26` AS `26`,
    `rad`.`27` AS `27`,
    `rad`.`28` AS `28`,
    `rad`.`29` AS `29`,
    `rad`.`30` AS `30`,
    `rad`.`31` AS `31`,
    `rad`.`32` AS `32`,
    `rad`.`33` AS `33`,
    `rad`.`34` AS `34`,
    `rad`.`35` AS `35`,
    `rad`.`36` AS `36`,
    `rad`.`37` AS `37`,
    `rad`.`38` AS `38`,
    `rad`.`39` AS `39`,
    `rad`.`40` AS `40`,
    `rad`.`41` AS `41`,
    `rad`.`42` AS `42`,
    `rad`.`43` AS `43`,
    `rad`.`44` AS `44`,
    `rad`.`45` AS `45`,
    `rad`.`46` AS `46`,
    `rad`.`47` AS `47`,
    `rad`.`48` AS `48`,
    `rad`.`49` AS `49`,
    `rad`.`50` AS `50`,
    `rad`.`51` AS `51`,
    `rad`.`52` AS `52`,
    `rad`.`53` AS `53`,
    `rad`.`54` AS `54`,
    `rad`.`55` AS `55`,
    `rad`.`56` AS `56`,
    `rad`.`57` AS `57`,
    `rad`.`58` AS `58`,
    `rad`.`59` AS `59`,
    `rad`.`60` AS `60`,
    `rad`.`61` AS `61`,
    `rad`.`62` AS `62`,
    `rad`.`63` AS `63`,
    `rad`.`64` AS `64`,
    `rad`.`65` AS `65`,
    `rad`.`66` AS `66`,
    `rad`.`67` AS `67`,
    `rad`.`68` AS `68`,
    `rad`.`69` AS `69`,
    `rad`.`70` AS `70`,
    `rad`.`row_id` AS `row_id`,
    `rad`.`helperperiod` AS `helperperiod`
from
    `rad`
union
all
select
    `rae`.`01` AS `01`,
    `rae`.`02` AS `02`,
    `rae`.`03` AS `03`,
    `rae`.`04` AS `04`,
    `rae`.`05` AS `05`,
    `rae`.`06` AS `06`,
    `rae`.`07` AS `07`,
    `rae`.`08` AS `08`,
    `rae`.`09` AS `09`,
    `rae`.`10` AS `10`,
    `rae`.`11` AS `11`,
    `rae`.`12` AS `12`,
    `rae`.`13` AS `13`,
    `rae`.`14` AS `14`,
    `rae`.`15` AS `15`,
    `rae`.`16` AS `16`,
    `rae`.`17` AS `17`,
    `rae`.`18` AS `18`,
    `rae`.`19` AS `19`,
    `rae`.`20` AS `20`,
    `rae`.`21` AS `21`,
    `rae`.`22` AS `22`,
    `rae`.`23` AS `23`,
    `rae`.`24` AS `24`,
    `rae`.`25` AS `25`,
    `rae`.`26` AS `26`,
    `rae`.`27` AS `27`,
    `rae`.`28` AS `28`,
    `rae`.`29` AS `29`,
    `rae`.`30` AS `30`,
    `rae`.`31` AS `31`,
    `rae`.`32` AS `32`,
    `rae`.`33` AS `33`,
    `rae`.`34` AS `34`,
    `rae`.`35` AS `35`,
    `rae`.`36` AS `36`,
    `rae`.`37` AS `37`,
    `rae`.`38` AS `38`,
    `rae`.`39` AS `39`,
    `rae`.`40` AS `40`,
    `rae`.`41` AS `41`,
    `rae`.`42` AS `42`,
    `rae`.`43` AS `43`,
    `rae`.`44` AS `44`,
    `rae`.`45` AS `45`,
    `rae`.`46` AS `46`,
    `rae`.`47` AS `47`,
    `rae`.`48` AS `48`,
    `rae`.`49` AS `49`,
    `rae`.`50` AS `50`,
    `rae`.`51` AS `51`,
    `rae`.`52` AS `52`,
    `rae`.`53` AS `53`,
    `rae`.`54` AS `54`,
    `rae`.`55` AS `55`,
    `rae`.`56` AS `56`,
    `rae`.`57` AS `57`,
    `rae`.`58` AS `58`,
    `rae`.`59` AS `59`,
    `rae`.`60` AS `60`,
    `rae`.`61` AS `61`,
    `rae`.`62` AS `62`,
    `rae`.`63` AS `63`,
    `rae`.`64` AS `64`,
    `rae`.`65` AS `65`,
    `rae`.`66` AS `66`,
    `rae`.`67` AS `67`,
    `rae`.`68` AS `68`,
    `rae`.`69` AS `69`,
    `rae`.`70` AS `70`,
    `rae`.`row_id` AS `row_id`,
    `rae`.`helperperiod` AS `helperperiod`
from
    `rae`
order by
    `row_id`;