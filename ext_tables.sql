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

create table tx_ximatypo3kesearchextended_vocabulary (
	uid int(11) unsigned not null auto_increment,
	pid int(11) default '0' not null,
	language int(11) default '0' not null,
	word varchar(100) default '' not null,
	records int(11) unsigned default '0' not null,
	endtime int(11) unsigned default '0' not null,

	primary key (uid),
	KEY tx_ximatypo3kesearchextended_lookup (pid,language,word)
);
