// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data425.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data425 _$Data425FromJson(Map<String, dynamic> json) => Data425(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data425ToJson(Data425 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
