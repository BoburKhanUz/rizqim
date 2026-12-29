// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_order_refunds_uuid_pay_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosOrderRefundsUuidPayRequestBody
_$V1PosOrderRefundsUuidPayRequestBodyFromJson(Map<String, dynamic> json) =>
    V1PosOrderRefundsUuidPayRequestBody(
      shiftUuid: json['shift_uuid'] as String,
      amount: json['amount'] as num,
      approvalToken: json['approval_token'] as String?,
    );

Map<String, dynamic> _$V1PosOrderRefundsUuidPayRequestBodyToJson(
  V1PosOrderRefundsUuidPayRequestBody instance,
) => <String, dynamic>{
  'shift_uuid': instance.shiftUuid,
  'amount': instance.amount,
  'approval_token': instance.approvalToken,
};
