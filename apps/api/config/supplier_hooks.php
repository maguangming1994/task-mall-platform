<?php

// Deployment-only mapping by supplier code. Never accept URLs or secrets from request data.
return json_decode(env('SUPPLIER_HOOKS_JSON', '{}'), true, 512, JSON_THROW_ON_ERROR);
