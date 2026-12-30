// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data435.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data435 _$Data435FromJson(Map<String, dynamic> json) => Data435(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data435ToJson(Data435 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
