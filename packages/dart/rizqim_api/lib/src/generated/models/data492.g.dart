// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data492.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data492 _$Data492FromJson(Map<String, dynamic> json) => Data492(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data492ToJson(Data492 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
