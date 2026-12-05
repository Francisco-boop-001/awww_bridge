\set ON_ERROR_STOP on

BEGIN;

DO $fixture$
DECLARE
    rejected_constraint text;
BEGIN
    IF current_database() !~ '^chim_awww_c3_[0-9]+_[0-9]+$' THEN
        RAISE EXCEPTION 'Refusing duplicate NPC fixture outside its disposable database';
    END IF;

    INSERT INTO public.core_npc_master (id, npc_name, refid, md5)
    VALUES (1, 'Awww C3 Fixture', '000A2C94', md5('awww-c3-first'));

    BEGIN
        INSERT INTO public.core_npc_master (id, npc_name, refid, md5)
        VALUES (2, 'Awww C3 Fixture', '0001A692', md5('awww-c3-second'));
        RAISE EXCEPTION 'The duplicate stored name was accepted';
    EXCEPTION WHEN unique_violation THEN
        GET STACKED DIAGNOSTICS rejected_constraint = CONSTRAINT_NAME;
        IF rejected_constraint IS DISTINCT FROM 'npc_master_npc_name_key' THEN
            RAISE;
        END IF;
    END;

    IF (SELECT count(*) FROM public.core_npc_master WHERE npc_name = 'Awww C3 Fixture') <> 1 THEN
        RAISE EXCEPTION 'Expected exactly one NPC after the duplicate was rejected';
    END IF;
END;
$fixture$;

ROLLBACK;
\echo PASS: PostgreSQL rejected the duplicate NPC name under npc_master_npc_name_key
