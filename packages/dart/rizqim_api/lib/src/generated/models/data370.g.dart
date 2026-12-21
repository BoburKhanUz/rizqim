// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data370.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data370 _$Data370FromJson(Map<String, dynamic> json) => Data370(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data370ToJson(Data370 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
