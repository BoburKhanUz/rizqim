// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data443.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data443 _$Data443FromJson(Map<String, dynamic> json) => Data443(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data443ToJson(Data443 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
