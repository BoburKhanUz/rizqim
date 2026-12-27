// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data316.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data316 _$Data316FromJson(Map<String, dynamic> json) => Data316(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data316ToJson(Data316 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
