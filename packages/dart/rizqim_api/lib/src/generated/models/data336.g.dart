// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data336.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data336 _$Data336FromJson(Map<String, dynamic> json) => Data336(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data336ToJson(Data336 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
