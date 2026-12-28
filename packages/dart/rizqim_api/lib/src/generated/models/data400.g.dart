// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data400.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data400 _$Data400FromJson(Map<String, dynamic> json) => Data400(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data400ToJson(Data400 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
