// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_courier_deliveries_uuid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1CourierDeliveriesUuidResponse _$GetV1CourierDeliveriesUuidResponseFromJson(
  Map<String, dynamic> json,
) => GetV1CourierDeliveriesUuidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data18.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1CourierDeliveriesUuidResponseToJson(
  GetV1CourierDeliveriesUuidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
