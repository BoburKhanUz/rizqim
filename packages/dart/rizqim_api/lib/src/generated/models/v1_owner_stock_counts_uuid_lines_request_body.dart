// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines25.dart';

part 'v1_owner_stock_counts_uuid_lines_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockCountsUuidLinesRequestBody {
  const V1OwnerStockCountsUuidLinesRequestBody({required this.lines});

  factory V1OwnerStockCountsUuidLinesRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockCountsUuidLinesRequestBodyFromJson(json);

  final List<Lines25> lines;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockCountsUuidLinesRequestBodyToJson(this);
}
