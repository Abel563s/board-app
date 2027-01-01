import { Head } from '@inertiajs/react';
import { Document, Page, pdfjs } from 'react-pdf';
import pdfjsWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import 'react-pdf/dist/Page/TextLayer.css';
import 'react-pdf/dist/Page/AnnotationLayer.css';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Download,
    Minus,
    Plus,
    Printer,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';

pdfjs.GlobalWorkerOptions.workerSrc = pdfjsWorker;

const pdfOptions = {
    disableRange: true,
    disableStream: true,
    disableAutoFetch: true,
    withCredentials: true,
};

type Guideline = {
    title: string;
    version: number;
    publication_date: string | null;
};

export default function GuidelineOpen({
    document,
    fileUrl,
    downloadUrl,
}: {
    document: Guideline;
    fileUrl: string;
    downloadUrl: string;
}) {
    const [pageNumber, setPageNumber] = useState(1);
    const [pageCount, setPageCount] = useState(0);
    const [scale, setScale] = useState(1);
    const [width, setWidth] = useState(960);
    const [loadError, setLoadError] = useState<string | null>(null);

    useEffect(() => {
        const updateWidth = () =>
            setWidth(Math.min(window.innerWidth - 32, 960));

        updateWidth();
        window.addEventListener('resize', updateWidth);

        return () => window.removeEventListener('resize', updateWidth);
    }, []);

    const onLoadSuccess = ({ numPages }: PDFDocumentProxy) => {
        setPageCount(numPages);
        setPageNumber(1);
        setLoadError(null);
    };

    return (
        <>
            <Head title={document.title} />
            <main className="flex min-h-screen flex-col bg-slate-100">
                <header className="flex flex-wrap items-center justify-between gap-4 border-b bg-white px-4 py-4 shadow-sm md:px-6 print:hidden">
                    <div className="flex min-w-0 items-center gap-3">
                        <Button asChild variant="outline" size="icon">
                            <a
                                href="/board/guidelines"
                                aria-label="Back to guidelines"
                            >
                                <ArrowLeft className="size-4" />
                            </a>
                        </Button>
                        <div className="min-w-0">
                            <h1 className="truncate font-semibold text-[#00515F]">
                                {document.title}
                            </h1>
                            <p className="text-xs text-slate-500">
                                Version {document.version}
                                {document.publication_date
                                    ? ` · Published ${dateLabel(document.publication_date)}`
                                    : ''}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Print document"
                            onClick={() => window.print()}
                        >
                            <Printer className="size-4" />
                        </Button>
                        <Button
                            asChild
                            className="bg-[#00515F] hover:bg-[#003e49]"
                        >
                            <a href={downloadUrl}>
                                <Download className="mr-2 size-4" />
                                Download
                            </a>
                        </Button>
                    </div>
                </header>

                <nav
                    className="flex items-center justify-center gap-2 border-b bg-white px-3 py-2 print:hidden"
                    aria-label="PDF controls"
                >
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label="Previous page"
                        disabled={pageNumber <= 1}
                        onClick={() =>
                            setPageNumber((current) => Math.max(1, current - 1))
                        }
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <span className="min-w-24 text-center text-sm text-slate-600">
                        {pageCount ? `${pageNumber} / ${pageCount}` : '— / —'}
                    </span>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label="Next page"
                        disabled={!pageCount || pageNumber >= pageCount}
                        onClick={() =>
                            setPageNumber((current) =>
                                Math.min(pageCount, current + 1),
                            )
                        }
                    >
                        <ChevronRight className="size-4" />
                    </Button>
                    <span className="mx-1 h-6 border-l" />
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label="Zoom out"
                        disabled={scale <= 0.6}
                        onClick={() =>
                            setScale((current) =>
                                Math.max(
                                    0.6,
                                    Math.round((current - 0.1) * 10) / 10,
                                ),
                            )
                        }
                    >
                        <Minus className="size-4" />
                    </Button>
                    <span className="w-12 text-center text-sm text-slate-600">
                        {Math.round(scale * 100)}%
                    </span>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label="Zoom in"
                        disabled={scale >= 2}
                        onClick={() =>
                            setScale((current) =>
                                Math.min(
                                    2,
                                    Math.round((current + 0.1) * 10) / 10,
                                ),
                            )
                        }
                    >
                        <Plus className="size-4" />
                    </Button>
                </nav>

                <section className="flex flex-1 justify-center overflow-auto p-4 md:p-6">
                    {loadError ? (
                        <div
                            className="m-auto max-w-xl rounded-xl border border-rose-200 bg-white p-6 text-center shadow-sm"
                            role="alert"
                        >
                            <h2 className="font-semibold text-rose-700">
                                Unable to display this PDF
                            </h2>
                            <p className="mt-2 text-sm break-words text-slate-600">
                                {loadError}
                            </p>
                        </div>
                    ) : (
                        <Document
                            file={fileUrl}
                            options={pdfOptions}
                            onLoadSuccess={onLoadSuccess}
                            onLoadError={(error) => setLoadError(error.message)}
                            loading={
                                <p className="m-auto text-sm text-slate-500">
                                    Loading document…
                                </p>
                            }
                        >
                            <Page
                                pageNumber={pageNumber}
                                width={Math.round(width * scale)}
                                renderTextLayer
                                renderAnnotationLayer
                                className="overflow-hidden rounded shadow-lg"
                            />
                        </Document>
                    )}
                </section>
            </main>
        </>
    );
}

function dateLabel(value: string): string {
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);
    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleDateString(undefined, {
              year: 'numeric',
              month: 'short',
              day: 'numeric',
          });
}
