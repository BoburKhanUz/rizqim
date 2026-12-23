// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_stock_counts_uuid_lines_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerStockCountsUuidLinesRequestBody
_$V1OwnerStockCountsUuidLinesRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerStockCountsUuidLinesRequestBody(
      lines: (json['lines'] as List<dynamic>)
          .map((e) => Lines25.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$V1OwnerStockCountsUuidLinesRequestBodyToJson(
  V1OwnerStockCountsUuidLinesRequestBody instance,
) => <String, dynamic>{'lines': instance.lines};
