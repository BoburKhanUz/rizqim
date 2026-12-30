// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data512.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data512 _$Data512FromJson(Map<String, dynamic> json) => Data512(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data512ToJson(Data512 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
