// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data507.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data507 _$Data507FromJson(Map<String, dynamic> json) => Data507(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data507ToJson(Data507 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
