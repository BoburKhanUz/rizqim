// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data30.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data30 _$Data30FromJson(Map<String, dynamic> json) => Data30(
  token: json['token'] as String,
  expiresAt: json['expires_at'] as String,
  user: User8.fromJson(json['user'] as Map<String, dynamic>),
  permissions: (json['permissions'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$Data30ToJson(Data30 instance) => <String, dynamic>{
  'token': instance.token,
  'expires_at': instance.expiresAt,
  'user': instance.user,
  'permissions': instance.permissions,
};
