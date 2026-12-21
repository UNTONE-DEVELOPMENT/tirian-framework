<?php
// rendered by Tirian\DX\Screen, only ever in dev
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <style>
        * {
            padding: 0px;
            margin: 0px;
            box-sizing: border-box;
        }

        html {
            height: 100%;
        }

        body {
            min-height: 100%;
            background-color: #04121f;
            color: #eee;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 80px 20px;

            &:before {
                content: "";
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background-image: linear-gradient(#2f4eff 1px, transparent 1px),
                linear-gradient(90deg, #2f4eff 1px, transparent 1px);
                background-size: 40px 40px;
                background-position: center;
                opacity: 0.32;
                mask-image: radial-gradient(circle at center, #000 10%, transparent 70%);
                pointer-events: none;
            }

            > .logo {
                position: absolute;
                top: 24px;
                left: 24px;
                opacity: 0.8;
                transition: opacity 0.15s;

                svg {
                    display: block;
                    width: 36px;
                    height: 36px;
                }

                &:hover {
                    opacity: 1;
                }
            }

            > .box {
                width: calc(40px * 19);
                max-width: 100%;
                min-height: calc(40px * 9);
                outline: 1px solid rgba(47, 78, 255, 0.35);
                background: radial-gradient(circle at center, rgba(47, 78, 255, 0.08), rgba(47, 78, 255, 0.02));
                backdrop-filter: blur(4px);
                padding: 28px;
                font-family: monospace;
                display: flex;
                flex-direction: column;

                code {
                    background: rgba(47, 78, 255, 0.1);
                    color: #8b9bff;
                    padding: 2px 6px;
                    border: 1px solid rgba(47, 78, 255, 0.2);
                    font-family: monospace;
                    font-size: 0.9em;
                }

                .eyebrow {
                    font-size: 11px;
                    letter-spacing: 0.12em;
                    color: #2f4eff;
                    text-transform: uppercase;
                    margin-bottom: 10px;
                    opacity: 0.9;
                }

                h1 {
                    font-size: 36px;
                    color: #8b9bff;
                    line-height: 1.1;
                    font-weight: 300;
                    margin-bottom: 12px;
                    overflow-wrap: anywhere;
                }

                .divider {
                    width: 100%;
                    height: 1px;
                    background: linear-gradient(90deg, rgba(47, 78, 255, 0.4), transparent);
                    margin-bottom: 16px;
                }

                p {
                    font-size: 18px;
                    color: #b5bcd6;
                    max-width: 90%;
                    line-height: 1.4;
                    margin-bottom: 24px;
                }

                ul {
                    list-style: none;
                    display: flex;
                    flex-direction: column;
                    gap: 6px;
                    margin-bottom: 24px;

                    li {
                        font-size: 15px;
                        color: #d5daf0;
                        padding-left: 18px;
                        position: relative;

                        &:before {
                            content: ">";
                            position: absolute;
                            left: 0;
                            color: #2f4eff;
                        }
                    }
                }

                details {
                    margin-bottom: 24px;
                    color: #b5bcd6;

                    summary {
                        cursor: pointer;
                        font-size: 14px;
                        color: rgba(139, 155, 255, 0.8);
                    }

                    pre {
                        margin-top: 12px;
                        font-size: 12px;
                        line-height: 1.5;
                        white-space: pre-wrap;
                        overflow-wrap: anywhere;
                        color: #9aa2c0;
                    }
                }

                small {
                    display: flex;
                    gap: 20px;
                    margin-top: auto;
                    border-top: 1px solid rgba(47, 78, 255, 0.15);
                    padding-top: 14px;
                    color: rgba(139, 155, 255, 0.5);
                    justify-content: space-between;
                    align-items: center;
                    overflow-wrap: anywhere;

                    a {
                        color: rgba(139, 155, 255, 0.8);
                        font-size: 15px;
                        flex-shrink: 0;
                    }
                }
            }
        }
    </style>
</head>
<body>
<a class="logo" href="https://tirian.cc" target="_blank"><?= $logo ?></a>
<div class="box">
    <span class="eyebrow"><?= e($eyebrow) ?></span>
    <h1><?= e($title) ?></h1>
    <div class="divider"></div>
    <?php if ($hint != "") { ?>
        <p><?= $hint ?></p>
    <?php } ?>
    <?php if (count($items) > 0) { ?>
        <ul>
            <?php foreach ($items as $item) { ?>
                <li><?= e($item) ?></li>
            <?php } ?>
        </ul>
    <?php } ?>
    <details>
        <summary>Stack trace</summary>
        <pre><?= e($trace) ?></pre>
    </details>
    <small>
        <span><?= e($location) ?></span>
        <a href="https://tirian.cc" target="_blank">Read the docs</a>
    </small>
</div>
</body>
</html>
