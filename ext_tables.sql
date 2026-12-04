CREATE TABLE pages (
    tx_mignutigeo_exclude smallint(5) unsigned DEFAULT '0' NOT NULL,
    tx_mignutigeo_article smallint(5) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE tx_mignutigeo_result (
    uid int(11) unsigned NOT NULL auto_increment,
    page int(11) unsigned DEFAULT '0' NOT NULL,
    page_default int(11) unsigned DEFAULT '0' NOT NULL,
    sys_language_uid int(11) DEFAULT '0' NOT NULL,
    score int(11) DEFAULT '0' NOT NULL,
    status varchar(8) DEFAULT '' NOT NULL,
    problems int(11) DEFAULT '0' NOT NULL,
    improvements int(11) DEFAULT '0' NOT NULL,
    words int(11) DEFAULT '0' NOT NULL,
    source varchar(16) DEFAULT '' NOT NULL,
    state varchar(40) DEFAULT '' NOT NULL,
    checks mediumtext,
    analyzed int(11) unsigned DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    UNIQUE KEY page (page),
    KEY page_default (page_default)
);

# Detail pages of records (study programmes, news …, see Classes/Domain/RecordPages.php): one row per URL, with the
# Markdown of the content area for llms-full.txt. record_key = sha1(site | source | URL).
CREATE TABLE tx_mignutigeo_record (
    uid int(11) unsigned NOT NULL auto_increment,
    record_key varchar(40) DEFAULT '' NOT NULL,
    site varchar(64) DEFAULT '' NOT NULL,
    record_source varchar(64) DEFAULT '' NOT NULL,
    record_table varchar(64) DEFAULT '' NOT NULL,
    record_uid int(11) unsigned DEFAULT '0' NOT NULL,
    detail_page int(11) unsigned DEFAULT '0' NOT NULL,
    sys_language_uid int(11) DEFAULT '0' NOT NULL,
    url varchar(2048) DEFAULT '' NOT NULL,
    title varchar(255) DEFAULT '' NOT NULL,
    description text,
    markdown mediumtext,
    noindex smallint(5) unsigned DEFAULT '0' NOT NULL,
    score int(11) DEFAULT '0' NOT NULL,
    status varchar(8) DEFAULT '' NOT NULL,
    problems int(11) DEFAULT '0' NOT NULL,
    improvements int(11) DEFAULT '0' NOT NULL,
    words int(11) DEFAULT '0' NOT NULL,
    source varchar(16) DEFAULT '' NOT NULL,
    state varchar(40) DEFAULT '' NOT NULL,
    fetch_error varchar(32) DEFAULT '' NOT NULL,
    checks mediumtext,
    analyzed int(11) unsigned DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    UNIQUE KEY record_key (record_key),
    KEY site (site, record_source)
);

# Daily totals only: day (Ymd), kind (bot = AI crawler, ref = visitor from an AI assistant), name (crawler token or
# assistant), path of the page. No IP address, no user agent string, no cookie, no time of day.
CREATE TABLE tx_mignutigeo_stat (
    uid int(11) unsigned NOT NULL auto_increment,
    site varchar(64) DEFAULT '' NOT NULL,
    day int(11) unsigned DEFAULT '0' NOT NULL,
    kind varchar(8) DEFAULT '' NOT NULL,
    name varchar(64) DEFAULT '' NOT NULL,
    path varchar(190) DEFAULT '' NOT NULL,
    hits int(11) unsigned DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    UNIQUE KEY entry (site, day, kind, name, path),
    KEY day (day)
);
