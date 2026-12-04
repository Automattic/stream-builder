<?php declare(strict_types=1);

/**
 * The StreamBuilder framework.
 * Copyright 2023 Automattic, Inc.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, write to the Free Software Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301 USA.
 */

namespace Test\Tumblr\StreamBuilder;

use Test\Mock\Tumblr\StreamBuilder\StreamElements\MockedPostRefElement;
use Tumblr\StreamBuilder\Exceptions\InappropriateCursorException;
use Tumblr\StreamBuilder\StreamCursors\StreamCursor;
use Tumblr\StreamBuilder\StreamElements\DerivedStreamElement;
use Tumblr\StreamBuilder\StreamElements\StreamElement;
use Tumblr\StreamBuilder\StreamFilterResult;
use Tumblr\StreamBuilder\StreamFilters\InverseFilter;
use Tumblr\StreamBuilder\StreamFilters\StreamFilter;
use Tumblr\StreamBuilder\StreamResult;
use Tumblr\StreamBuilder\Streams\CursorlessFilteredStream;
use Tumblr\StreamBuilder\Streams\FilteredStream;
use Tumblr\StreamBuilder\Streams\Stream;

/**
 * Class FilterStreamTest
 *
 * @covers \Tumblr\StreamBuilder\Streams\FilteredStream
 * @covers \Tumblr\StreamBuilder\Streams\CursorlessFilteredStream
 */
class FilterStreamTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Test enumerate behavior.
     * @return void
     */
    public function test_enumerate_no_retry()
    {
        /** @var StreamElement|\PHPUnit\Framework\MockObject\MockObject $el */
        $el = $this->getMockBuilder(StreamElement::class)->disableOriginalConstructor()->getMock();
        $released_el = $el;

        /** @var Stream|\PHPUnit\Framework\MockObject\MockObject $inner_stream */
        $inner_stream = $this->getMockBuilder(Stream::class)->disableOriginalConstructor()->getMock();
        $inner_stream->expects($this->once())
            ->method('_enumerate')
            ->willReturn(new StreamResult(true, [$el, $el, $el, $el, $el]));

        /** @var StreamFilter|\PHPUnit\Framework\MockObject\MockObject $filter */
        $filter = $this->getMockBuilder(StreamFilter::class)->setConstructorArgs(['ello'])->getMock();
        $filter->expects($this->once())
            ->method('filter_inner')
            ->willReturn(new StreamFilterResult([$el, $el, $el], [$released_el, $released_el]));

        $stream = new FilteredStream($inner_stream, $filter, 'bar_foo', 0, 0);
        $result = $stream->enumerate(5);
        $this->assertSame(3, $result->get_size());
        $this->assertTrue($result->is_exhaustive());
    }

    /**
     * Test enumerate behavior.
     * @return void
     */
    public function test_enumerate_0_raw_batch()
    {
        /** @var Stream|\PHPUnit\Framework\MockObject\MockObject $inner_stream */
        $inner_stream = $this->getMockBuilder(Stream::class)->disableOriginalConstructor()->getMock();
        $inner_stream->expects($this->once())
            ->method('_enumerate')
            ->willReturn(new StreamResult(true, []));

        /** @var StreamFilter|\PHPUnit\Framework\MockObject\MockObject $filter */
        $filter = $this->getMockBuilder(StreamFilter::class)->setConstructorArgs(['ello'])->getMock();

        $stream = new FilteredStream($inner_stream, $filter, 'bar_foo', 0, 0);
        $result = $stream->enumerate(5);
        $this->assertSame(0, $result->get_size());
        $this->assertTrue($result->is_exhaustive());
    }

    /**
     * Test enumerate behavior.
     * @return void
     */
    public function test_enumerate_retry()
    {
        $retry_cursor = $this->getMockBuilder(StreamCursor::class)
            ->disableOriginalConstructor()
            ->getMockForAbstractClass();
        /** @var Stream|\PHPUnit\Framework\MockObject\MockObject $inner_stream */
        $inner_stream = $this->getMockBuilder(Stream::class)->disableOriginalConstructor()->getMock();

        /** @var StreamElement|\PHPUnit\Framework\MockObject\MockObject $el */
        $el = $this->getMockBuilder(StreamElement::class)->setConstructorArgs(['cool', $retry_cursor])->getMock();
        $released_el = $el;

        $retry_cursor->expects($this->any())
            ->method('_can_combine_with')
            ->willReturn(true);

        $retry_cursor->expects($this->any())
            ->method('_combine_with')
            ->willReturn($retry_cursor);

        $inner_stream->expects($this->exactly(3))
            ->method('_enumerate')
            ->willReturn(new StreamResult(false, [$el, $el, $el, $el, $el, $el]));

        /** @var StreamFilter|\PHPUnit\Framework\MockObject\MockObject $filter */
        $filter = $this->getMockBuilder(StreamFilter::class)->setConstructorArgs(['ello'])->getMock();
        $filter->expects($this->exactly(3))
            ->method('filter_inner')
            ->willReturn(new StreamFilterResult([$el, $el], [$released_el, $released_el, $released_el, $released_el]));

        $stream = new FilteredStream($inner_stream, $filter, 'bar_foo', 2, 0.2);
        $result = $stream->enumerate(5);
        $this->assertSame(5, $result->get_size());
        $this->assertFalse($result->is_exhaustive());
    }

    /**
     * Test enumerate with inappropriate cursor.
     */
    public function test_enumerate_exception()
    {
        $this->expectException(InappropriateCursorException::class);
        /** @var Stream $inner_stream */
        $inner_stream = $this->getMockBuilder(Stream::class)->disableOriginalConstructor()->getMockForAbstractClass();
        /** @var StreamFilter|\PHPUnit\Framework\MockObject\MockObject $filter */
        $filter = $this->getMockBuilder(StreamFilter::class)->setConstructorArgs(['ello'])->getMock();

        $stream = new FilteredStream($inner_stream, $filter, 'amazing_stream');
        $cursor = $this->getMockBuilder(StreamCursor::class)
            ->disableOriginalConstructor()
            ->getMockForAbstractClass();
        $cursor->expects($this->once())
            ->method('to_string')
            ->willReturn('amazing_inappropriate_cursor');

        $stream->enumerate(10, $cursor);
    }

    /**
     * Test enumerate when skip_filters is true
     * @return void
     */
    public function test_enumerate_skip_filters()
    {
        /** @var StreamElement|\PHPUnit\Framework\MockObject\MockObject $el */
        $el = $this->getMockBuilder(StreamElement::class)->disableOriginalConstructor()->getMock();
        $released_el = $el;

        /** @var Stream|\PHPUnit\Framework\MockObject\MockObject $inner_stream */
        $inner_stream = $this->getMockBuilder(Stream::class)->disableOriginalConstructor()->getMock();
        $inner_stream->expects($this->once())
            ->method('_enumerate')
            ->willReturn(new StreamResult(false, [$el, $el, $el, $el, $el]));

        /** @var StreamFilter|\PHPUnit\Framework\MockObject\MockObject $filter */
        $filter = $this->getMockBuilder(StreamFilter::class)->setConstructorArgs(['ello'])->getMock();
        $filter->expects($this->never())
            ->method('filter_inner')
            ->willReturn(new StreamFilterResult([$el, $el, $el], [$released_el, $released_el]));

        $stream = new FilteredStream($inner_stream, $filter, 'bar_foo', 0, 0, true);
        $result = $stream->enumerate(5);
        $this->assertSame(5, $result->get_size());
    }

    /**
     * Tests the is_exhaustive behavior when the final retry filters out all elements.
     *
     * When the last inner stream result is filtered to nothing, the result should
     * still be marked as exhaustive only if the inner stream declared it so.
     *
     * @dataProvider provide_final_retry_exhaustion_cases
     * @param bool $final_inner_exhausted Whether the final inner stream result is marked as exhaustive.
     * @param bool $expected_exhaustive The expected value of the is_exhaustive flag in the result.
     * /
     */
    public function test_is_exhaustive_when_final_retry_filters_all(bool $final_inner_exhausted, bool $expected_exhaustive)
    {
        $keep = new MockedPostRefElement(123, 234);
        $drop = new MockedPostRefElement(567, 899);

        $inner_stream = $this->createMock(Stream::class);
        $inner_stream->expects($this->exactly(2))
            ->method('_enumerate')
            ->willReturnOnConsecutiveCalls(
                new StreamResult(false, [$keep]),
                new StreamResult($final_inner_exhausted, [$drop])
            );

        $filter = $this->createMock(StreamFilter::class);
        $filter->expects($this->exactly(2))
            ->method('filter_inner')
            ->willReturnOnConsecutiveCalls(
                new StreamFilterResult([$keep], []),
                new StreamFilterResult([], [])
            );

        $filtered_stream = new FilteredStream($inner_stream, $filter, 'test', 1, 0.0);
        $stream_result = $filtered_stream->enumerate(3);

        $this->assertSame(1, $stream_result->get_size());
        $this->assertSame($expected_exhaustive, $stream_result->is_exhaustive());

        $elements = $stream_result->get_elements();
        $this->assertCount(1, $elements);
        $this->assertSame($keep, $elements[0]->get_original_element());
    }

    /**
     * Data provider for test_is_exhaustive_when_final_retry_filters_all
     * @return iterable
     */
    public function provide_final_retry_exhaustion_cases(): iterable
    {
        yield 'inner_not_exhausted' => [false, false];
        yield 'inner_exhausted' => [true, true];
    }

    /**
     * Tests that an inverted filter's final removed set is notified, not the inner filter's released set.
     * @dataProvider provide_filtering_stream_classes
     * @param string $stream_class The filtering stream to test.
     * @return void
     */
    public function test_enumerate_notifies_elements_removed_after_inversion(string $stream_class)
    {
        $released_by_inner = $this->build_element(1, 0);
        $retained_by_inner = $this->build_element(2, 1);

        $inner_filter = $this->createMock(StreamFilter::class);
        $inner_filter->method('filter_inner')->willReturn(new StreamFilterResult([$retained_by_inner], [$released_by_inner]));

        $inner_stream = $this->createMock(Stream::class);
        $inner_stream->method('_enumerate')->willReturn(new StreamResult(true, [$released_by_inner, $retained_by_inner]));

        $stream = new $stream_class($inner_stream, new InverseFilter('inverse', $inner_filter), 'test', 0, 0.0);
        $result = $stream->enumerate(2);

        $this->assertSame([$released_by_inner], array_map(fn (StreamElement $e) => $e->get_original_element(), $result->get_elements()));
    }

    /**
     * Tests that removed elements are notified on every retry, through the original of a derived element.
     * @dataProvider provide_filtering_stream_classes
     * @param string $stream_class The filtering stream to test.
     * @return void
     */
    public function test_enumerate_notifies_filtered_out_elements_on_each_retry(string $stream_class)
    {
        $first_kept = $this->build_element(1, 0);
        $first_dropped = $this->build_element(2, 1);
        $second_kept = $this->build_element(3, 0);
        $second_dropped = $this->build_element(4, 1);
        $derived_first_dropped = new DerivedStreamElement($first_dropped, 'mixer');
        $derived_second_dropped = new DerivedStreamElement($second_dropped, 'mixer');

        $inner_stream = $this->createMock(Stream::class);
        $inner_stream->expects($this->exactly(2))
            ->method('_enumerate')
            ->willReturnOnConsecutiveCalls(
                new StreamResult(false, [$first_kept, $derived_first_dropped]),
                new StreamResult(true, [$second_kept, $derived_second_dropped])
            );

        $filter = $this->createMock(StreamFilter::class);
        $filter->expects($this->exactly(2))
            ->method('filter_inner')
            ->willReturnOnConsecutiveCalls(
                new StreamFilterResult([$first_kept], [$derived_first_dropped]),
                new StreamFilterResult([$second_kept], [$derived_second_dropped])
            );

        $stream = new $stream_class($inner_stream, $filter, 'test', 1, 0.0);
        $result = $stream->enumerate(2);

        $this->assertSame(2, $result->get_size());
    }

    /**
     * Builds an element that expects on_filtered_out() a given number of times.
     * @param int $post_id The post id.
     * @param int $filtered_out_count How many times on_filtered_out() should be called.
     * @return MockedPostRefElement
     */
    private function build_element(int $post_id, int $filtered_out_count): MockedPostRefElement
    {
        $element = $this->getMockBuilder(MockedPostRefElement::class)
            ->setConstructorArgs([$post_id, 100 + $post_id])
            ->onlyMethods(['on_filtered_out'])
            ->getMock();
        $element->expects($this->exactly($filtered_out_count))->method('on_filtered_out');
        return $element;
    }

    /**
     * Data provider for the on_filtered_out tests.
     * @return iterable
     */
    public function provide_filtering_stream_classes(): iterable
    {
        yield 'filtered_stream' => [FilteredStream::class];
        yield 'cursorless_filtered_stream' => [CursorlessFilteredStream::class];
    }
}
