// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_counts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockCountsResponse _$GetV1OwnerStockCountsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockCountsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data261.fromJson(json['data'] as Map<String, dynamic>),
  meta: Meta3.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockCountsResponseToJson(
  GetV1OwnerStockCountsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
  'meta': instance.meta,
};
