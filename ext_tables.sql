create table pages (
	tx_ximatypo3kesearchextended_ranking decimal(5,2) default null
);

create table tx_kesearch_indexerconfig (
	tx_ximatypo3kesearchextended_ranking decimal(5,2) default '1.00' not null,
	tx_ximatypo3kesearchextended_ranking_files tinyint(1) unsigned default '0' not null
);

create table tx_kesearch_index (
	tx_ximatypo3kesearchextended_ranking decimal(5,2) default '1.00' not null
);
