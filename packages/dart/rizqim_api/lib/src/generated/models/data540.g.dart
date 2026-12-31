// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data540.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data540 _$Data540FromJson(Map<String, dynamic> json) => Data540(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data540ToJson(Data540 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
