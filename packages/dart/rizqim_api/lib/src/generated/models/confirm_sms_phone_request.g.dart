// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'confirm_sms_phone_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ConfirmSmsPhoneRequest _$ConfirmSmsPhoneRequestFromJson(
  Map<String, dynamic> json,
) => ConfirmSmsPhoneRequest(
  branchId: (json['branch_id'] as num).toInt(),
  phone: json['phone'] as String,
  code: json['code'] as String,
);

Map<String, dynamic> _$ConfirmSmsPhoneRequestToJson(
  ConfirmSmsPhoneRequest instance,
) => <String, dynamic>{
  'branch_id': instance.branchId,
  'phone': instance.phone,
  'code': instance.code,
};
