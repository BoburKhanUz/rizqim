// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_owner_stock_thresholds_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1OwnerStockThresholdsResponse _$PutV1OwnerStockThresholdsResponseFromJson(
  Map<String, dynamic> json,
) => PutV1OwnerStockThresholdsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data278.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1OwnerStockThresholdsResponseToJson(
  PutV1OwnerStockThresholdsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
