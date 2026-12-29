// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data329.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data329 _$Data329FromJson(Map<String, dynamic> json) => Data329(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data329ToJson(Data329 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
