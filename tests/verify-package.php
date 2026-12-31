<?php

declare(strict_types=1);

use OireMark\OireMarkProfile;

/**
 * OmPHP, a parser for the OireMark markup language
 * Copyright © 2026 André Polykanine, Oire Software, https://oire.org/
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

/*
 * Run by CI with only the autoloader of the package installed without development dependencies.
 * From Task 3 of plan 001 on, this converts a short document.
 */
if (OireMarkProfile::from('full') !== OireMarkProfile::Full) {
    fwrite(STDERR, 'The installed package does not work.' . PHP_EOL);
    exit(1);
}

echo 'The installed package works.', PHP_EOL;
