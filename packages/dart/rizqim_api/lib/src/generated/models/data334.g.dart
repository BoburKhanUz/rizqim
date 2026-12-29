// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data334.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data334 _$Data334FromJson(Map<String, dynamic> json) => Data334(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data334ToJson(Data334 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
