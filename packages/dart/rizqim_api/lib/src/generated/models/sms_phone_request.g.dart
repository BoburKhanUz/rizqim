// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sms_phone_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SmsPhoneRequest _$SmsPhoneRequestFromJson(Map<String, dynamic> json) =>
    SmsPhoneRequest(
      branchId: (json['branch_id'] as num).toInt(),
      phone: json['phone'] as String,
    );

Map<String, dynamic> _$SmsPhoneRequestToJson(SmsPhoneRequest instance) =>
    <String, dynamic>{'branch_id': instance.branchId, 'phone': instance.phone};
