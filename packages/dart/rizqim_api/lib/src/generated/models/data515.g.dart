// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data515.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data515 _$Data515FromJson(Map<String, dynamic> json) => Data515(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data515ToJson(Data515 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
