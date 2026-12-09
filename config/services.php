<?php
return ['gemini'=>['key'=>env('GEMINI_API_KEY'),'model'=>env('GEMINI_MODEL','gemini-3.5-flash-lite'),'fallback_model'=>env('GEMINI_FALLBACK_MODEL','gemini-3.1-flash-lite')],'search'=>['provider'=>env('SEARCH_PROVIDER','gemini'),'key'=>env('SEARCH_API_KEY')]];
