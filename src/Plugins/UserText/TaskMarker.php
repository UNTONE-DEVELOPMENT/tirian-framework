<?php

namespace Tirian\Plugins\UserText;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

// the boxes of a task list as text, inputs aren't allowed
class TaskMarker implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer)
    {
        if ($node->isChecked()) {
            return "☑";
        }
        return "☐";
    }
}
