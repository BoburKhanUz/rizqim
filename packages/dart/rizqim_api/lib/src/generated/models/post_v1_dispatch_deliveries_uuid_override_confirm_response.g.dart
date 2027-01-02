// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_deliveries_uuid_override_confirm_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchDeliveriesUuidOverrideConfirmResponse
_$PostV1DispatchDeliveriesUuidOverrideConfirmResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchDeliveriesUuidOverrideConfirmResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data65.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic>
_$PostV1DispatchDeliveriesUuidOverrideConfirmResponseToJson(
  PostV1DispatchDeliveriesUuidOverrideConfirmResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
