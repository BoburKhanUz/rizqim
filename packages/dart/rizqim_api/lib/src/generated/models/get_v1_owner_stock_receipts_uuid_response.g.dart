// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_receipts_uuid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockReceiptsUuidResponse
_$GetV1OwnerStockReceiptsUuidResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerStockReceiptsUuidResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data265.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerStockReceiptsUuidResponseToJson(
  GetV1OwnerStockReceiptsUuidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
