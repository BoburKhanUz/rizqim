// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_orders_uuid_assign_courier_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OrdersUuidAssignCourierRequestBody
_$V1OrdersUuidAssignCourierRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OrdersUuidAssignCourierRequestBody(
      courierId: (json['courier_id'] as num).toInt(),
      expectStatus: json['expect_status'] == null
          ? null
          : ExpectStatus.fromJson(json['expect_status'] as String?),
    );

Map<String, dynamic> _$V1OrdersUuidAssignCourierRequestBodyToJson(
  V1OrdersUuidAssignCourierRequestBody instance,
) => <String, dynamic>{
  'courier_id': instance.courierId,
  'expect_status': instance.expectStatus,
};
