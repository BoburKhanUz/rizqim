// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data533.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data533 _$Data533FromJson(Map<String, dynamic> json) => Data533(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data533ToJson(Data533 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
