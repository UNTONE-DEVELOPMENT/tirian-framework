<?php

namespace Tirian\Plugins\UserText;

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

// >:3 and >w< at the start of a line are faces, not quotes
class FaceParser implements BlockStartParserInterface
{
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || $cursor->getNextNonSpaceCharacter() !== ">") {
            return BlockStart::none();
        }
        if (preg_match('/^\s*>([:;=]|[\w.\/^-]+<)/u', $cursor->getRemainder()) !== 1) {
            return BlockStart::none();
        }
        return BlockStart::abort();
    }
}
