// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data8 _$Data8FromJson(Map<String, dynamic> json) => Data8(
  sent: json['sent'] as bool,
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data8ToJson(Data8 instance) => <String, dynamic>{
  'sent': instance.sent,
  'resend_in': instance.resendIn,
};
