// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_counts_uuid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockCountsUuidResponse _$GetV1OwnerStockCountsUuidResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockCountsUuidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data263.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockCountsUuidResponseToJson(
  GetV1OwnerStockCountsUuidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
