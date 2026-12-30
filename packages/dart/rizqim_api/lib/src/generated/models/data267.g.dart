// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data267.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data267 _$Data267FromJson(Map<String, dynamic> json) => Data267(
  voucher: Voucher.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data267ToJson(Data267 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
