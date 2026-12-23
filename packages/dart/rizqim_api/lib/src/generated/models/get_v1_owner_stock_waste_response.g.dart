// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_waste_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockWasteResponse _$GetV1OwnerStockWasteResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockWasteResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data279.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockWasteResponseToJson(
  GetV1OwnerStockWasteResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
