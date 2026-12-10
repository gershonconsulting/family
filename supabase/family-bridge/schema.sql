CREATE TABLE IF NOT EXISTS public.family_app_tokens (
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(), token_hash text NOT NULL UNIQUE,
 tree_id uuid NOT NULL REFERENCES public.trees(id),
 contributor_id uuid NOT NULL REFERENCES public.contributors(id),
 expires_at timestamptz NOT NULL, revoked_at timestamptz,
 created_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE public.family_app_tokens ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.family_app_tokens FROM anon,authenticated;
GRANT SELECT ON public.family_app_tokens TO service_role;

CREATE TABLE IF NOT EXISTS public.claim_reviews (
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(), claim_id uuid NOT NULL REFERENCES public.claims(id),
 contributor_id uuid NOT NULL REFERENCES public.contributors(id),
 previous_status text NOT NULL, status text NOT NULL, created_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE public.claim_reviews ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.claim_reviews FROM anon,authenticated;
GRANT SELECT,INSERT ON public.claim_reviews TO service_role;
GRANT SELECT ON public.trees,public.people,public.tree_people,public.sources,public.contributors TO service_role;
GRANT SELECT,INSERT,UPDATE ON public.claims TO service_role;
CREATE INDEX IF NOT EXISTS claims_subject_created_idx ON public.claims(subject_person_id,created_at);
CREATE INDEX IF NOT EXISTS claims_related_idx ON public.claims(related_person_id);
CREATE INDEX IF NOT EXISTS claims_source_idx ON public.claims(primary_source_id);
CREATE INDEX IF NOT EXISTS claims_author_idx ON public.claims(entered_by_contributor_id);
CREATE INDEX IF NOT EXISTS sources_contributor_idx ON public.sources(contributor_id);

CREATE OR REPLACE FUNCTION public.family_append_changes(p_token_id uuid,p_person_id uuid,p_revision text,p_changes jsonb)
RETURNS integer LANGUAGE plpgsql SECURITY INVOKER SET search_path=public,pg_temp AS $$
DECLARE app public.family_app_tokens; c jsonb; latest timestamptz; n integer:=0;
BEGIN
 SELECT * INTO app FROM public.family_app_tokens WHERE id=p_token_id AND revoked_at IS NULL AND expires_at>now();
 IF NOT FOUND THEN RAISE EXCEPTION 'Invalid application token'; END IF;
 IF NOT EXISTS (SELECT 1 FROM public.tree_people WHERE tree_id=app.tree_id AND person_id=p_person_id) THEN RAISE EXCEPTION 'Unknown person'; END IF;
 PERFORM pg_advisory_xact_lock(hashtextextended(p_person_id::text,0));
 SELECT max(created_at) INTO latest FROM public.claims WHERE subject_person_id=p_person_id;
 IF latest IS DISTINCT FROM nullif(p_revision,'')::timestamptz THEN RAISE EXCEPTION 'Stale profile. Refresh and review changes.'; END IF;
 IF jsonb_typeof(p_changes)<>'array' OR jsonb_array_length(p_changes)>20 OR jsonb_array_length(p_changes)=0 THEN RAISE EXCEPTION 'Invalid changes'; END IF;
 FOR c IN SELECT * FROM jsonb_array_elements(p_changes) LOOP
  IF c->>'predicate' NOT IN ('given_names','family_name','birth_surname','birth_date','birth_place','death_date','notes') OR length(c->>'value')>10000 OR c->>'value' IS NULL THEN RAISE EXCEPTION 'Invalid attribute'; END IF;
  IF NOT EXISTS (SELECT 1 FROM public.sources WHERE id=(c->>'source_id')::uuid AND tree_id=app.tree_id) THEN RAISE EXCEPTION 'Evidence source required'; END IF;
  INSERT INTO public.claims(tree_id,subject_person_id,claim_kind,predicate,value_text,primary_source_id,entered_by_contributor_id,status,confidence,notes)
  VALUES(app.tree_id,p_person_id,'attribute',c->>'predicate',c->>'value',(c->>'source_id')::uuid,app.contributor_id,'proposed','unknown','Family application contribution; earlier claims retained.');
  n:=n+1;
 END LOOP;
 RETURN n;
END $$;
REVOKE ALL ON FUNCTION public.family_append_changes(uuid,uuid,text,jsonb) FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.family_append_changes(uuid,uuid,text,jsonb) TO service_role;

CREATE OR REPLACE FUNCTION public.family_review_claim(p_token_id uuid,p_claim_id uuid,p_status text)
RETURNS void LANGUAGE plpgsql SECURITY INVOKER SET search_path=public,pg_temp AS $$
DECLARE app public.family_app_tokens; old_status text;
BEGIN
 SELECT * INTO app FROM public.family_app_tokens WHERE id=p_token_id AND revoked_at IS NULL AND expires_at>now();
 IF NOT FOUND OR p_status NOT IN ('confirmed','disputed') THEN RAISE EXCEPTION 'Invalid review'; END IF;
 SELECT status INTO old_status FROM public.claims WHERE id=p_claim_id AND tree_id=app.tree_id FOR UPDATE;
 IF NOT FOUND THEN RAISE EXCEPTION 'Unknown claim'; END IF;
 UPDATE public.claims SET status=p_status WHERE id=p_claim_id;
 INSERT INTO public.claim_reviews(claim_id,contributor_id,previous_status,status) VALUES(p_claim_id,app.contributor_id,old_status,p_status);
END $$;
REVOKE ALL ON FUNCTION public.family_review_claim(uuid,uuid,text) FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.family_review_claim(uuid,uuid,text) TO service_role;
