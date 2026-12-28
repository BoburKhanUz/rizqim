// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data328.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data328 _$Data328FromJson(Map<String, dynamic> json) => Data328(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data328ToJson(Data328 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
