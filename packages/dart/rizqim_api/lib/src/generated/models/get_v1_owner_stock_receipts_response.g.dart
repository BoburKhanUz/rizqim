// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_receipts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockReceiptsResponse _$GetV1OwnerStockReceiptsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockReceiptsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data274.fromJson(json['data'] as Map<String, dynamic>),
  meta: Meta5.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockReceiptsResponseToJson(
  GetV1OwnerStockReceiptsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
  'meta': instance.meta,
};
