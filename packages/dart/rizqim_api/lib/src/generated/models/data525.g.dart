// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data525.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data525 _$Data525FromJson(Map<String, dynamic> json) => Data525(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data525ToJson(Data525 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
