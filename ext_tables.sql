create table pages (
	tx_ximatypo3kesearchextended_ranking decimal(5,2) default null
);

create table tx_kesearch_indexerconfig (
	tx_ximatypo3kesearchextended_ranking decimal(5,2) default '1.00' not null,
	tx_ximatypo3kesearchextended_ranking_files tinyint(1) unsigned default '0' not null
);

create table tx_kesearch_index (
	tx_ximatypo3kesearchextended_ranking decimal(5,2) default '1.00' not null,
	tx_ximatypo3kesearchextended_keywords text,

	FULLTEXT INDEX tx_ximatypo3kesearchextended_keywords (tx_ximatypo3kesearchextended_keywords),
	FULLTEXT INDEX tx_ximatypo3kesearchextended_contentkeywords (title,content,hidden_content,tx_ximatypo3kesearchextended_keywords)
);

create table tx_kesearch_stat_search (
	KEY tx_ximatypo3kesearchextended_phrase (pid,language,searchphrase(100))
);
