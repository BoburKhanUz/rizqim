// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_counts_uuid_variance_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockCountsUuidVarianceResponse
_$GetV1OwnerStockCountsUuidVarianceResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockCountsUuidVarianceResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data270.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockCountsUuidVarianceResponseToJson(
  GetV1OwnerStockCountsUuidVarianceResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
