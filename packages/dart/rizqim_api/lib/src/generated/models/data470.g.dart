// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data470.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data470 _$Data470FromJson(Map<String, dynamic> json) => Data470(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data470ToJson(Data470 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
