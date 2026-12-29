// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data509.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data509 _$Data509FromJson(Map<String, dynamic> json) => Data509(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data509ToJson(Data509 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
