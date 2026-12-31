// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data527.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data527 _$Data527FromJson(Map<String, dynamic> json) => Data527(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data527ToJson(Data527 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
