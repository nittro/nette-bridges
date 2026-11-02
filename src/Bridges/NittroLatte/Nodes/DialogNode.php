<?php

namespace Nittro\Bridges\NittroLatte\Nodes;

use Latte\CompileException;
use Latte\Compiler\Nodes\AreaNode;
use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use Latte\Compiler\Nodes\Php\Scalar\NullNode;
use Latte\Compiler\Nodes\Php\Scalar\StringNode;
use Latte\Compiler\Nodes\StatementNode;
use Latte\Compiler\PrintContext;
use Latte\Compiler\Tag;

class DialogNode extends StatementNode {
    public ExpressionNode $target;
    public ?ExpressionNode $targetSnippet = null;

    public ?ExpressionNode $keepTarget = null;
    public ?ExpressionNode $keepTargetSnippet = null;

    public ?ArrayNode $args = null;

    public StringNode $dialogType;
    public ?bool $keep = false;
    public ?bool $current = false;
    public ?bool $self = false;

    /**
     * @throws CompileException
     */
    public static function create(Tag $tag): self {
        $tag->expectArguments();
        $tag->outputMode = $tag::OutputKeepIndentation;
        if(!$tag->isNAttribute()) throw new CompileException("Tag {$tag->name} can only be used as n:{$tag->name}");

        $node = $tag->node = new self;

        // "dialog" -> null, "dialog.form" -> "form", "dialog.iframe" -> "iframe"
        $node->dialogType = new StringNode(preg_replace('/^dialog\.?/', '', $tag->name));

        // n:dialog="@current:..." or n:dialog="@self:..."
        if($tag->parser->stream->tryConsume('@')) {
            $node->self = $tag->parser->stream->tryConsume('self') !== null;
            $node->current = $tag->parser->stream->tryConsume('current') !== null;
            $node->target = new StringNode($node->self ? "self" : "current");
        } else {
            // The normal syntax is n:dialog="target:..."
            $node->target = $tag->parser->parseExpression();
        }

        if($tag->parser->stream->tryConsume(':') === null) {
            $node->args = new ArrayNode();
            $node->targetSnippet = new NullNode();
            return $node;
        }

        // if there is keep, then the form is
        if(($node->self || $node->current) && $tag->parser->stream->tryConsume('keep') !== null) {
            $node->keep = true;

            // n:dialog.form="@current:keep, keepTarget:keepTargetSnippet"
            $tag->parser->stream->consume(',');
            $node->keepTarget= $tag->parser->parseExpression();
            $tag->parser->stream->consume(':');
            $node->keepTargetSnippet = $tag->parser->parseExpression();
        } else {
            // n:dialog="....:targetSnippet"
            $node->targetSnippet = $tag->parser->parseExpression();
        }

        // Alternatively, arguments can follow, like
        // n:dialog.iframe="email:content, classes => nittro-dialog-wide"
        if(!$tag->parser->isEnd()) {
            $tag->parser->stream->consume(',');
            $node->args = $tag->parser->parseArguments();
        } else $node->args = new ArrayNode();

        return $node;
    }

    public function print(PrintContext $context): string {
        // We are generating something like:
        // data-dialog='{"dlg-account-settlement-form":{"type":"form","source":"snippet-account-settlement-content","options":{"classes":"nittro-dialog-wide"}}}'
        // data-dialog='{"self":{"source":"snippet-chovani-content"}}'
        // data-dialog='{"current":true,"dlg--tag":{"type":"form","source":"snippet--content"}}'

        // n:dialog.form="form"
        // data-dialog='{"dlg-pokladna-form":{"type":"form","source":"snippet-pokladna-form"}}'

        // n:dialog.iframe="email:content, classes => nittro-dialog-wide"
        // data-dialog='{"dlg-messages-email-content":{"type":"iframe","options":{"classes":"nittro-dialog-wide"}}}'

        // data-dialog='{"dlg-unsentMessages-email-content":{"type":"iframe","options":{"classes":"nittro-dialog-wide"}}}'

        // current state:
        // data-dialog='{"dlg-unsentMessages-email-content":{"type":"iframe","options":{"classes":"nittro-dialog-wide"}}}'

        $target = $this->target;
        $targetSnippet = $this->targetSnippet;
        if($this->keep) {
            $target = $this->keepTarget;
            $targetSnippet = $this->keepTargetSnippet;
        }

        return $context->format(<<<'PHP'
            $__dialogType = %2.node;
            $__dialogOptions = %6.node;
            
            $__target = %1.node;
            $__targetSnippet = %5.node;
            if($__targetSnippet === null && $__dialogType !== "iframe") $__targetSnippet = $__target;
            
            $__dialogId = %3.dump || %4.dump ? $__target : $this->global->nittro->getDialogId($__target); // target
            if($__dialogType === "iframe") $__dialogId = $this->global->nittro->getDialogId($__target . '-' . $__targetSnippet); // dialog

            $__dialogParams = [];
            if($__dialogType) $__dialogParams['type'] = $__dialogType; // type
            if($__dialogType !== "iframe") $__dialogParams['source'] = $this->global->snippetDriver->getHtmlId($__targetSnippet); // target snippet
            if(%7.dump) $__dialogParams['current'] = %4.dump; // current
            if($__dialogOptions) $__dialogParams['options'] = $__dialogOptions; // options
            
            $__dialogData = [$__dialogId => $__dialogParams];

            echo 'data-dialog="' . %escape(json_encode($__dialogData)) . '"'; %0.line
            PHP,
            $this->position,
            $target,
            $this->dialogType,
            $this->self,
            $this->current,
            $targetSnippet,
            $this->args,
            $this->keep
        );
    }

    public function &getIterator(): \Generator {
        yield $this->target;
        yield $this->dialogType;
        if($this->targetSnippet) yield $this->targetSnippet;
        if($this->keepTarget) yield $this->keepTarget;
        if($this->keepTargetSnippet) yield $this->keepTargetSnippet;
        if($this->args) yield $this->args;
    }
}
