// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data483.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data483 _$Data483FromJson(Map<String, dynamic> json) => Data483(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data483ToJson(Data483 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
