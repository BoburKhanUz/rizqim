// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data371.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data371 _$Data371FromJson(Map<String, dynamic> json) => Data371(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data371ToJson(Data371 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
