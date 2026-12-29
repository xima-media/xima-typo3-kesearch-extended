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
	tx_ximatypo3kesearchextended_wordparts longtext,

	FULLTEXT INDEX tx_ximatypo3kesearchextended_keywords (tx_ximatypo3kesearchextended_keywords),
	FULLTEXT INDEX tx_ximatypo3kesearchextended_contentkeywords (title,content,hidden_content,tx_ximatypo3kesearchextended_keywords),
	FULLTEXT INDEX tx_ximatypo3kesearchextended_wordparts (tx_ximatypo3kesearchextended_wordparts)
);

create table tx_kesearch_stat_search (
	KEY tx_ximatypo3kesearchextended_phrase (pid,language,searchphrase(100))
);

create table tx_kesearch_stat_word (
	KEY tx_ximatypo3kesearchextended_search (pid,language,resultsfound,tstamp)
);

create table tx_ximatypo3kesearchextended_dismissed_phrase (
	uid int(11) unsigned not null auto_increment,
	pid int(11) default '0' not null,
	language int(11) default '0' not null,
	searchphrase text,
	tstamp int(11) unsigned default '0' not null,

	primary key (uid),
	KEY tx_ximatypo3kesearchextended_phrase (pid,language,searchphrase(100))
);

create table tx_ximatypo3kesearchextended_asked_phrase (
	uid int(11) unsigned not null auto_increment,
	pid int(11) default '0' not null,
	language int(11) default '0' not null,
	searchphrase text,

	primary key (uid),
	KEY tx_ximatypo3kesearchextended_phrase (pid,language,searchphrase(100))
);

create table tx_ximatypo3kesearchextended_managed (
	uid int(11) unsigned not null auto_increment,
	site varchar(255) default '' not null,
	tablename varchar(64) default '' not null,
	record_uid int(11) unsigned default '0' not null,
	identity varchar(255) default '' not null,
	parent_uid int(11) unsigned default '0' not null,
	language int(11) default '0' not null,
	source_file text,
	file_hash char(64) default '' not null,
	record_hash char(64) default '' not null,
	payload mediumtext,
	tstamp int(11) unsigned default '0' not null,

	primary key (uid),
	KEY record (tablename,record_uid)
);

create table tx_ximatypo3kesearchextended_vocabulary (
	uid bigint unsigned not null auto_increment,
	pid int(11) default '0' not null,
	language int(11) default '0' not null,
	word varchar(100) default '' not null,
	records int(11) unsigned default '0' not null,
	endtime int(11) unsigned default '0' not null,

	primary key (uid),
	KEY tx_ximatypo3kesearchextended_lookup (pid,language,word)
);

# The column "embedding VECTOR(n)" is added by EmbeddingSchema, TYPO3 cannot parse the type.
create table tx_ximatypo3kesearchextended_embedding (
	index_uid int(11) unsigned default '0' not null,
	chunk smallint(5) unsigned default '0' not null,
	content_hash char(64) default '' not null,
	model varchar(255) default '' not null,

	primary key (index_uid,chunk),
	KEY model (model)
) ENGINE=InnoDB;

create table tt_content (
	tx_ximatypo3kesearchextended_pages text,
	tx_ximatypo3kesearchextended_limit smallint(5) unsigned default '5' not null
);
