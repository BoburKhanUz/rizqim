// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data340.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data340 _$Data340FromJson(Map<String, dynamic> json) => Data340(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data340ToJson(Data340 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
