-- Demo content: two sites, English and German (fallback type "free")
INSERT INTO pages (uid, pid, sorting, doktype, title, slug, is_siteroot, fe_group, sys_language_uid, l10n_parent, tx_ximatypo3kesearchextended_ranking, tx_kesearch_tags) VALUES
(1, 0, 1, 1, 'Home', '/', 1, '', 0, 0, NULL, ''),
(101, 0, 1, 1, 'Startseite', '/', 1, '', 1, 1, NULL, ''),
(2, 1, 2, 1, 'Search', '/search', 0, '', 0, 0, NULL, ''),
(102, 1, 2, 1, 'Suche', '/suche', 0, '', 1, 2, NULL, ''),
(3, 1, 3, 1, 'Products', '/products', 0, '', 0, 0, 2, ''),
(103, 1, 3, 1, 'Produkte', '/produkte', 0, '', 1, 3, NULL, ''),
(4, 3, 4, 1, 'Travel notebook', '/products/notebook', 0, '', 0, 0, NULL, '1'),
(104, 3, 4, 1, 'Reise-Notebook', '/produkte/reise-notebook', 0, '', 1, 4, NULL, '1'),
(5, 3, 5, 1, 'Office laptop', '/products/laptop', 0, '', 0, 0, NULL, '1'),
(105, 3, 5, 1, 'Büro-Laptop', '/produkte/buero-laptop', 0, '', 1, 5, NULL, '1'),
(6, 3, 6, 1, 'Shoulder bag', '/products/bag', 0, '', 0, 0, NULL, '1'),
(106, 3, 6, 1, 'Umhängetasche', '/produkte/umhaengetasche', 0, '', 1, 6, NULL, '1'),
(7, 1, 7, 1, 'News', '/news', 0, '', 0, 0, NULL, ''),
(107, 1, 7, 1, 'Neuigkeiten', '/neuigkeiten', 0, '', 1, 7, NULL, ''),
(8, 7, 8, 1, 'Notebook fair', '/news/fair', 0, '', 0, 0, NULL, '2'),
(108, 7, 8, 1, 'Notebook-Messe', '/neuigkeiten/notebook-messe', 0, '', 1, 8, NULL, '2'),
(9, 7, 9, 1, 'New library', '/news/library', 0, '', 0, 0, NULL, '2'),
(109, 7, 9, 1, 'Neue Bibliothek', '/neuigkeiten/neue-bibliothek', 0, '', 1, 9, NULL, '2'),
(10, 1, 10, 1, 'Member prices', '/members', 0, '1', 0, 0, NULL, ''),
(110, 1, 10, 1, 'Mitgliederpreise', '/mitgliederpreise', 0, '1', 1, 10, NULL, ''),
(11, 1, 11, 1, 'Login', '/login', 0, '', 0, 0, NULL, ''),
(111, 1, 11, 1, 'Anmeldung', '/anmeldung', 0, '', 1, 11, NULL, ''),
(12, 1, 12, 1, 'Contact', '/contact', 0, '', 0, 0, NULL, ''),
(112, 1, 12, 1, 'Kontakt', '/kontakt', 0, '', 1, 12, NULL, ''),
(13, 1, 13, 1, 'Delivery', '/delivery', 0, '', 0, 0, NULL, ''),
(113, 1, 13, 1, 'Lieferung', '/lieferung', 0, '', 1, 13, NULL, ''),
(14, 1, 14, 1, 'Imprint', '/imprint', 0, '', 0, 0, NULL, ''),
(114, 1, 14, 1, 'Impressum', '/impressum', 0, '', 1, 14, NULL, ''),
(20, 1, 20, 254, 'Search storage', '/storage', 0, '', 0, 0, NULL, ''),
(50, 0, 50, 1, 'Second site', '/', 1, '', 0, 0, NULL, ''),
(115, 0, 50, 1, 'Zweite Website', '/', 1, '', 1, 50, NULL, ''),
(51, 50, 51, 1, 'Search', '/search', 0, '', 0, 0, NULL, ''),
(116, 50, 51, 1, 'Suche', '/suche', 0, '', 1, 51, NULL, ''),
(52, 50, 52, 1, 'Notebook repair', '/repair', 0, '', 0, 0, NULL, ''),
(117, 50, 52, 1, 'Notebook-Reparatur', '/notebook-reparatur', 0, '', 1, 52, NULL, ''),
(53, 50, 53, 1, 'Opening hours', '/opening-hours', 0, '', 0, 0, NULL, ''),
(118, 50, 53, 1, 'Öffnungszeiten', '/oeffnungszeiten', 0, '', 1, 53, NULL, ''),
(54, 50, 54, 1, 'Directions', '/directions', 0, '', 0, 0, NULL, ''),
(119, 50, 54, 1, 'Anfahrt', '/anfahrt', 0, '', 1, 54, NULL, ''),
(60, 50, 60, 254, 'Search storage', '/storage', 0, '', 0, 0, NULL, '');

INSERT INTO tt_content (uid, pid, sorting, CType, header, bodytext, sys_language_uid, colPos, pi_flexform, pages) VALUES
(100, 1, 1, 'text', 'Home', '<p>Welcome to the demo shop.</p>', 0, 0, '', ''),
(101, 1, 1, 'text', 'Startseite', '<p>Willkommen im Demo-Shop.</p>', 1, 0, '', ''),
(103, 3, 1, 'text', 'Products', '<p>Hardware for offices and schools.</p>', 0, 0, '', ''),
(104, 3, 1, 'text', 'Produkte', '<p>Technik für Büros und Schulen.</p>', 1, 0, '', ''),
(105, 4, 1, 'text', 'Travel notebook', '<p>Light, silent and with a long battery life.</p>', 0, 0, '', ''),
(106, 4, 1, 'text', 'Reise-Notebook', '<p>Leicht, leise und mit langer Akkulaufzeit.</p>', 1, 0, '', ''),
(107, 5, 1, 'text', 'Office laptop', '<p>A laptop with a docking station.</p>', 0, 0, '', ''),
(108, 5, 1, 'text', 'Büro-Laptop', '<p>Ein Laptop mit Dockingstation.</p>', 1, 0, '', ''),
(109, 6, 1, 'text', 'Shoulder bag', '<p>Fits every notebook up to 14 inches.</p>', 0, 0, '', ''),
(110, 6, 1, 'text', 'Umhängetasche', '<p>Passt für jedes Notebook bis 14 Zoll.</p>', 1, 0, '', ''),
(111, 7, 1, 'text', 'News', '<p>Stories from our team.</p>', 0, 0, '', ''),
(112, 7, 1, 'text', 'Neuigkeiten', '<p>Geschichten aus unserem Team.</p>', 1, 0, '', ''),
(113, 8, 1, 'text', 'Notebook fair', '<p>The notebook fair shows every notebook of the year. Notebook makers meet in Hamburg.</p>', 0, 0, '', ''),
(114, 8, 1, 'text', 'Notebook-Messe', '<p>Die Notebook-Messe zeigt jedes Notebook des Jahres. Die Hersteller treffen sich in Hamburg.</p>', 1, 0, '', ''),
(115, 9, 1, 'text', 'New library', '<p>The city library opens a reading room.</p>', 0, 0, '', ''),
(116, 9, 1, 'text', 'Neue Bibliothek', '<p>Die Stadtbibliothek eröffnet einen Lesesaal.</p>', 1, 0, '', ''),
(117, 10, 1, 'text', 'Member prices', '<p>Secret notebook discount for members.</p>', 0, 0, '', ''),
(118, 10, 1, 'text', 'Mitgliederpreise', '<p>Geheimer Notebook-Rabatt für Mitglieder.</p>', 1, 0, '', ''),
(120, 12, 1, 'text', 'Contact', '<p>Call us or visit our office.</p>', 0, 0, '', ''),
(121, 12, 1, 'text', 'Kontakt', '<p>Rufen Sie an oder besuchen Sie unser Büro.</p>', 1, 0, '', ''),
(122, 13, 1, 'text', 'Delivery', '<p>Parcels arrive within three days.</p>', 0, 0, '', ''),
(123, 13, 1, 'text', 'Lieferung', '<p>Pakete kommen innerhalb von drei Tagen an.</p>', 1, 0, '', ''),
(124, 14, 1, 'text', 'Imprint', '<p>Example Ltd.</p>', 0, 0, '', ''),
(125, 14, 1, 'text', 'Impressum', '<p>Beispiel GmbH.</p>', 1, 0, '', ''),
(126, 50, 1, 'text', 'Second site', '<p>A separate website with its own index.</p>', 0, 0, '', ''),
(127, 50, 1, 'text', 'Zweite Website', '<p>Eine eigene Website mit eigenem Index.</p>', 1, 0, '', ''),
(129, 52, 1, 'text', 'Notebook repair', '<p>We repair every notebook.</p>', 0, 0, '', ''),
(130, 52, 1, 'text', 'Notebook-Reparatur', '<p>Wir reparieren jedes Notebook.</p>', 1, 0, '', ''),
(131, 53, 1, 'text', 'Opening hours', '<p>Monday to Friday.</p>', 0, 0, '', ''),
(132, 53, 1, 'text', 'Öffnungszeiten', '<p>Montag bis Freitag.</p>', 1, 0, '', ''),
(133, 54, 1, 'text', 'Directions', '<p>Take the tram to the station.</p>', 0, 0, '', ''),
(134, 54, 1, 'text', 'Anfahrt', '<p>Mit der Straßenbahn zum Bahnhof.</p>', 1, 0, '', ''),
(900, 2, 1, 'ke_search_pi1', '', '', -1, 0, '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="MAIN"><language index="lDEF"><field index="resultPage"><value index="vDEF">2</value></field><field index="cssFile"><value index="vDEF"></value></field><field index="showTextInsteadOfResults"><value index="vDEF">0</value></field><field index="showNoResultsText"><value index="vDEF">0</value></field><field index="countSearchPhrases"><value index="vDEF">1</value></field></language></sheet><sheet index="sorting"><language index="lDEF"><field index="sortByAdmin"><value index="vDEF">score desc</value></field><field index="sortWithoutSearchword"><value index="vDEF">sortdate desc</value></field><field index="showSortInFrontend"><value index="vDEF">0</value></field></language></sheet><sheet index="view"><language index="lDEF"><field index="highlightSword"><value index="vDEF">1</value></field><field index="resultLinkTarget"><value index="vDEF">_self</value></field><field index="resultLinkTargetFiles"><value index="vDEF">_blank</value></field><field index="previewMode"><value index="vDEF">abstract</value></field><field index="resultChars"><value index="vDEF">200</value></field><field index="resultsNumeration"><value index="vDEF">1</value></field></language></sheet><sheet index="pagebrowser"><language index="lDEF"><field index="pagebrowserAtBottom"><value index="vDEF">1</value></field><field index="resultsPerPage"><value index="vDEF">10</value></field><field index="maxPagesInPagebrowser"><value index="vDEF">10</value></field></language></sheet><sheet index="filter"><language index="lDEF"><field index="filters"><value index="vDEF">1</value></field></language></sheet></data></T3FlexForms>', '20'),
(901, 2, 2, 'ke_search_pi2', '', '', -1, 0, '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="MAIN"><language index="lDEF"><field index="loadFlexformsFromOtherCE"><value index="vDEF">900</value></field></language></sheet></data></T3FlexForms>', '20'),
(902, 51, 1, 'ke_search_pi1', '', '', -1, 0, '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="MAIN"><language index="lDEF"><field index="resultPage"><value index="vDEF">51</value></field><field index="cssFile"><value index="vDEF"></value></field><field index="showTextInsteadOfResults"><value index="vDEF">0</value></field><field index="showNoResultsText"><value index="vDEF">0</value></field><field index="countSearchPhrases"><value index="vDEF">1</value></field></language></sheet><sheet index="sorting"><language index="lDEF"><field index="sortByAdmin"><value index="vDEF">score desc</value></field><field index="sortWithoutSearchword"><value index="vDEF">sortdate desc</value></field><field index="showSortInFrontend"><value index="vDEF">0</value></field></language></sheet><sheet index="view"><language index="lDEF"><field index="highlightSword"><value index="vDEF">1</value></field><field index="resultLinkTarget"><value index="vDEF">_self</value></field><field index="resultLinkTargetFiles"><value index="vDEF">_blank</value></field><field index="previewMode"><value index="vDEF">abstract</value></field><field index="resultChars"><value index="vDEF">200</value></field><field index="resultsNumeration"><value index="vDEF">1</value></field></language></sheet><sheet index="pagebrowser"><language index="lDEF"><field index="pagebrowserAtBottom"><value index="vDEF">1</value></field><field index="resultsPerPage"><value index="vDEF">10</value></field><field index="maxPagesInPagebrowser"><value index="vDEF">10</value></field></language></sheet><sheet index="filter"><language index="lDEF"><field index="filters"><value index="vDEF"></value></field></language></sheet></data></T3FlexForms>', '60'),
(903, 51, 2, 'ke_search_pi2', '', '', -1, 0, '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="MAIN"><language index="lDEF"><field index="loadFlexformsFromOtherCE"><value index="vDEF">902</value></field></language></sheet></data></T3FlexForms>', '60'),
(904, 11, 1, 'felogin_login', '', '', -1, 0, '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="settings.pages"><value index="vDEF">20</value></field></language></sheet></data></T3FlexForms>', '');

INSERT INTO tx_kesearch_filters (uid, pid, sys_language_uid, l10n_parent, title, options, rendertype) VALUES
(1, 20, 0, 0, 'Topic', '1,2', 'select'),
(2, 20, 1, 1, 'Thema', '3,4', 'select');

INSERT INTO tx_kesearch_filteroptions (uid, pid, sys_language_uid, l10n_parent, title, tag, slug, sorting) VALUES
(1, 20, 0, 0, 'Products', 'products', 'products', 1),
(2, 20, 0, 0, 'News', 'news', 'news', 2),
(3, 20, 1, 1, 'Produkte', 'products', 'produkte', 1),
(4, 20, 1, 2, 'Neuigkeiten', 'news', 'neuigkeiten', 2);

INSERT INTO tx_kesearch_indexerconfig (uid, pid, title, type, storagepid, startingpoints_recursive, index_content_with_restrictions, index_use_page_tags, index_page_doctypes, content_fields, contenttypes) VALUES
(1, 20, 'Pages of the demo shop', 'page', '20', '1', 'no', 0, '1', 'bodytext', 'text'),
(2, 60, 'Pages of the second site', 'page', '60', '50', 'no', 0, '1', 'bodytext', 'text');

INSERT INTO fe_groups (uid, pid, title) VALUES
(1, 20, 'Members');

INSERT INTO fe_users (uid, pid, username, password, usergroup) VALUES
(1, 20, 'member', '$argon2i$v=19$m=65536,t=16,p=1$ZUZaRHY2cGlIRHdGYnhWNA$DkGTWuM+wB9QQmLfDx/X73PzhWhdOcP/UaOb9MPa83Q', '1');

INSERT INTO tx_ximatypo3kesearchextended_synonym (uid, pid, sys_language_uid, l10n_parent, terms, mode) VALUES
(1, 20, 0, 0, 'laptop\nnotebook\nportable computer', 'equivalent'),
(2, 20, 1, 1, 'Laptop\nNotebook\ntragbarer Rechner', 'equivalent'),
(3, 20, -1, 0, 'pc\nlaptop', 'one_way'),
(4, 60, 0, 0, 'repair\nservice', 'equivalent');

INSERT INTO tx_ximatypo3kesearchextended_expectation (uid, pid, sys_language_uid, phrase, record, max_position) VALUES
(1, 60, 0, 'notebook service', 'pages_52', 1),
(2, 60, 1, 'Straßenbahn', 'pages_54', 1);

-- Searches without results on several days, for the module "Searches without results"
INSERT INTO tx_kesearch_stat_search (pid, searchphrase, tstamp, hits, tagsagainst, language) VALUES
(20, 'docking station', UNIX_TIMESTAMP() - 86400 * 2, 0, '', 0),
(20, 'docking station', UNIX_TIMESTAMP() - 86400 * 5, 0, '', 0),
(20, 'docking station', UNIX_TIMESTAMP() - 86400 * 9, 0, '', 0),
(20, 'docking station', UNIX_TIMESTAMP() - 86400 * 12, 0, '', 0),
(20, 'tablet stand', UNIX_TIMESTAMP() - 86400 * 1, 0, '', 0),
(20, 'tablet stand', UNIX_TIMESTAMP() - 86400 * 3, 0, '', 0),
(20, 'tablet stand', UNIX_TIMESTAMP() - 86400 * 8, 0, '', 0),
(20, 'warranty', UNIX_TIMESTAMP() - 86400 * 4, 0, '', 0),
(20, 'warranty', UNIX_TIMESTAMP() - 86400 * 6, 0, '', 0),
(20, 'warranty', UNIX_TIMESTAMP() - 86400 * 7, 0, '', 0),
(20, 'garantie', UNIX_TIMESTAMP() - 86400 * 2, 0, '', 1),
(20, 'garantie', UNIX_TIMESTAMP() - 86400 * 4, 0, '', 1),
(20, 'garantie', UNIX_TIMESTAMP() - 86400 * 6, 0, '', 1);

INSERT INTO tx_kesearch_stat_word (pid, word, tstamp, pageid, resultsfound, language) VALUES
(20, 'docking', UNIX_TIMESTAMP() - 86400 * 2, 2, 0, 0),
(20, 'docking', UNIX_TIMESTAMP() - 86400 * 5, 2, 0, 0),
(20, 'docking', UNIX_TIMESTAMP() - 86400 * 9, 2, 0, 0),
(20, 'docking', UNIX_TIMESTAMP() - 86400 * 12, 2, 0, 0),
(20, 'tablet', UNIX_TIMESTAMP() - 86400 * 1, 2, 0, 0),
(20, 'tablet', UNIX_TIMESTAMP() - 86400 * 3, 2, 0, 0),
(20, 'tablet', UNIX_TIMESTAMP() - 86400 * 8, 2, 0, 0),
(20, 'warranty', UNIX_TIMESTAMP() - 86400 * 4, 2, 0, 0),
(20, 'warranty', UNIX_TIMESTAMP() - 86400 * 6, 2, 0, 0),
(20, 'warranty', UNIX_TIMESTAMP() - 86400 * 7, 2, 0, 0),
(20, 'garantie', UNIX_TIMESTAMP() - 86400 * 2, 2, 0, 1),
(20, 'garantie', UNIX_TIMESTAMP() - 86400 * 4, 2, 0, 1),
(20, 'garantie', UNIX_TIMESTAMP() - 86400 * 6, 2, 0, 1);

-- Successful searches on several days, for the content element "Most searched pages"
INSERT INTO tt_content (uid, pid, sorting, CType, header, sys_language_uid, colPos, tx_ximatypo3kesearchextended_pages, tx_ximatypo3kesearchextended_limit) VALUES
(905, 2, 3, 'ximatypo3kesearchextended_mostsearched', 'Most searched', 0, 0, '13', 4),
(906, 2, 3, 'ximatypo3kesearchextended_mostsearched', 'Meistgesucht', 1, 0, '13', 4);

INSERT INTO tx_kesearch_stat_search (pid, searchphrase, tstamp, hits, tagsagainst, language) VALUES
(20, 'travel notebook', UNIX_TIMESTAMP() - 86400 * 1, 1, '', 0),
(20, 'travel notebook', UNIX_TIMESTAMP() - 86400 * 3, 1, '', 0),
(20, 'travel notebook', UNIX_TIMESTAMP() - 86400 * 6, 1, '', 0),
(20, 'travel notebook', UNIX_TIMESTAMP() - 86400 * 10, 1, '', 0),
(20, 'shoulder bag', UNIX_TIMESTAMP() - 86400 * 2, 1, '', 0),
(20, 'shoulder bag', UNIX_TIMESTAMP() - 86400 * 4, 1, '', 0),
(20, 'shoulder bag', UNIX_TIMESTAMP() - 86400 * 9, 1, '', 0),
(20, 'umhängetasche', UNIX_TIMESTAMP() - 86400 * 2, 1, '', 1),
(20, 'umhängetasche', UNIX_TIMESTAMP() - 86400 * 5, 1, '', 1),
(20, 'umhängetasche', UNIX_TIMESTAMP() - 86400 * 8, 1, '', 1);

-- Similar pages appear once the index has embeddings, until then only the editorial link
INSERT INTO tt_content (uid, pid, sorting, CType, header, sys_language_uid, colPos, tx_ximatypo3kesearchextended_pages, tx_ximatypo3kesearchextended_limit) VALUES
(907, 4, 2, 'ximatypo3kesearchextended_related', 'You may also like', 0, 0, '13', 4),
(908, 4, 2, 'ximatypo3kesearchextended_related', 'Das könnte Sie auch interessieren', 1, 0, '13', 4);
