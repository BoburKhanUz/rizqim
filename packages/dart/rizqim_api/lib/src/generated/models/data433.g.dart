// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data433.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data433 _$Data433FromJson(Map<String, dynamic> json) => Data433(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data433ToJson(Data433 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
